<?php
// app/controllers/LocationsController.php

if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
  require_once APPROOT . '/models/ActionLog.php';
}
if (!class_exists('Lab') && defined('APPROOT') && is_file(APPROOT . '/models/Lab.php')) {
  require_once APPROOT . '/models/Lab.php';
}
if (!class_exists('Classroom') && defined('APPROOT') && is_file(APPROOT . '/models/Classroom.php')) {
  require_once APPROOT . '/models/Classroom.php';
}

class LocationsController extends Controller
{
  private $locationModel;
  private $spareModel;

  public function __construct()
  {
    if (function_exists('requireCan')) {
      requireCan('locations.view', 'dashboard/index');
    } elseif (function_exists('requirePermission')) {
      requirePermission('locations.view', 'dashboard/index');
    } elseif (function_exists('requireLogin')) {
      requireLogin();
    }

    $this->locationModel = $this->model('Location');
    $this->spareModel    = $this->model('SparePart');
  }

  /**
   * جلب المواقع المسموح بها للدور الحالي حسب نطاق المواقع (all / locations / own)
   */
  private function getScopedLocations(): array
  {
    $all = method_exists($this->locationModel, 'getAll') ? ($this->locationModel->getAll() ?: []) : [];
    $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;

    if (is_array($allowedLocs)) {
      if (empty($allowedLocs)) {
        return [];
      }
      $clean = array_map('intval', $allowedLocs);
      return array_values(array_filter($all, fn($l) => in_array((int)($l->id ?? 0), $clean, true)));
    }

    return $all;
  }

  /**
   * التحقق من أن الموقع يقع ضمن نطاق المواقع المصرح بها للمستخدم الحالي
   */
  private function isLocationInScope(int $locId): bool
  {
    if ($locId <= 0) {
      return false;
    }
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
      return true;
    }

    $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
    if ($allowedLocs === null) {
      return true;
    }

    if (empty($allowedLocs)) {
      return false;
    }

    return in_array($locId, array_map('intval', $allowedLocs), true);
  }

  public function index()
  {
    // مزامنة المعامل والقاعات كموقع فرعي تحت مقرها (مرة واحدة بالطلب)
    $labInfo = [];
    $classroomInfo = [];
    $placeInfo = [];
    try {
      if (class_exists('Lab')) {
        $labModel = new Lab();
        // مزامنة كل المقرات ودمج المباني المكررة صيانة شجرة:
        // تعديل+حذف مواقع ونطاق غير مقيد، ومو وقت المعاينة.
        if (class_exists('Location') && Location::canMaintainBuildingTree()) {
          $labModel->syncAllLocations();
        }
        $labInfo = $labModel->labInfoByLocation();
      }
    } catch (Throwable $e) {}
    try {
      if (class_exists('Classroom')) {
        $classroomModel = new Classroom();
        if (class_exists('Location') && Location::canMaintainBuildingTree()) {
          $classroomModel->syncAllLocations();
        }
        $classroomInfo = $classroomModel->classroomInfoByLocation();
        $placeInfo = $classroomModel->classroomInfoByLocation(Classroom::WAREHOUSE_OFFICE_TYPES);
      }
    } catch (Throwable $e) {}
    $locations = $this->getScopedLocations();
    // إبقاء معلومات المعامل والقاعات ضمن نطاق المواقع المسموح فقط
    $visibleIds = array_map(fn($l) => (int)($l->id ?? 0), $locations);
    $labInfo = array_filter($labInfo, fn($k) => in_array((int)$k, $visibleIds, true), ARRAY_FILTER_USE_KEY);
    $classroomInfo = array_filter($classroomInfo, fn($k) => in_array((int)$k, $visibleIds, true), ARRAY_FILTER_USE_KEY);
    $placeInfo = array_filter($placeInfo, fn($k) => in_array((int)$k, $visibleIds, true), ARRAY_FILTER_USE_KEY);

    $duplicatePreview = null;
    if ($this->canCleanupDuplicatePlaces()) {
      try {
        $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        $duplicatePreview = $this->locationModel->duplicatePlacePreview(
          is_array($allowed) ? $visibleIds : null
        );
        if (($duplicatePreview['counts']['duplicates'] ?? 0) === 0
            && ($duplicatePreview['counts']['reclassify'] ?? 0) === 0
            && ($duplicatePreview['counts']['review'] ?? 0) === 0) {
          $duplicatePreview = null;
        }
      } catch (Throwable $e) {
        error_log('[LocationsController duplicate preview] ' . $e->getMessage());
      }
    }

    $data = [
      'locations' => $locations,
      'duplicate_preview' => $duplicatePreview,
      'can_cleanup_duplicates' => $this->canCleanupDuplicatePlaces(),
      'lab_info'  => $labInfo,
      'classroom_info' => $classroomInfo,
      'place_info' => $placeInfo,
      'name_ar'   => '',
      'name_en'   => '',
      'type'      => 'College',
      'parent_id' => '',
      'name_err'  => '',
      'can_merge' => $this->canMergeLocations(),
    ];

    $this->view('locations/index', $data);
  }

  public function add()
  {
    if (function_exists('requireCan')) {
      requireCan('locations.create', 'locations/index');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('locations/index'));
      return;
    }

    if (function_exists('verify_csrf')) {
      verify_csrf(url('locations/index'));
    }

    $parentId    = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
    $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;

    // التحقق من نطاق المواقع عند الإضافة
    if ($parentId !== null) {
      if (!$this->isLocationInScope($parentId)) {
        flash('access_denied', t('msg_location_parent_scope'), 'alert alert-danger');
        redirect(url('locations/index'));
        return;
      }
    } else {
      // إضافة موقع رئيسي (بدون أب) تتطلب أن يكون نطاق الدور "كل المواقع"
      if (is_array($allowedLocs)) {
        flash('access_denied', t('msg_location_top_level_add'), 'alert alert-danger');
        redirect(url('locations/index'));
        return;
      }
    }

    $data = [
      'name_ar'   => trim((string)($_POST['name_ar'] ?? '')),
      'name_en'   => trim((string)($_POST['name_en'] ?? '')),
      'type'      => trim((string)($_POST['type'] ?? 'Building')),
      'parent_id' => $parentId,
      'name_err'  => '',
    ];

    if ($data['name_ar'] === '') {
      $data['name_err'] = t('msg_location_name_ar_required');
    }

    if (!empty($data['name_err'])) {
      $data['locations'] = $this->getScopedLocations();
      $this->view('locations/index', $data);
      return;
    }

    if ($this->locationModel->add($data)) {
      if (method_exists($this->locationModel, 'audit')) {
        $this->locationModel->audit($parentId ?: 0, $_SESSION['user_id'] ?? null, 'add_location', json_encode($data, JSON_UNESCAPED_UNICODE));
      }
      if (class_exists('ActionLog')) {
        ActionLog::record([
          'module'      => 'assets',
          'action_type' => 'create',
          'item_id'     => 0,
          'item_name'   => 'موقع: ' . $data['name_ar'],
          'location_id' => $parentId,
          'note'        => 'أضاف موقع / معمل جديد (' . $data['type'] . ')',
        ]);
      }

      flash('location_msg', t('msg_location_added'));
      redirect(url('locations/index'));
      return;
    }

    die('حدث خطأ في قاعدة البيانات أثناء إضافة الموقع، يرجى المحاولة مرة أخرى');
  }

  public function edit($id = null)
  {
    if (function_exists('requireCan')) {
      requireCan('locations.edit', 'locations/index');
    }

    if (empty($id)) {
      $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    }
    $id = (int)$id;

    if ($id <= 0) {
      flash('location_msg', t('msg_location_invalid_id'), 'alert alert-danger');
      redirect(url('locations/index'));
      return;
    }

    if (!$this->isLocationInScope($id)) {
      flash('access_denied', t('msg_location_out_of_scope'), 'alert alert-danger');
      redirect(url('locations/index'));
      return;
    }

    $location = $this->locationModel->getLocationById($id);
    if (!$location) {
      flash('location_msg', t('msg_location_not_found'), 'alert alert-danger');
      redirect(url('locations/index'));
      return;
    }

    // POST actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      if (function_exists('verify_csrf')) {
        verify_csrf(url('locations/edit', ['id' => $id]));
      }

      // 1) حفظ بيانات الموقع
      if (isset($_POST['save_location'])) {
        $newParentId = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
        $oldParentId = !empty($location->parent_id) ? (int)$location->parent_id : null;
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;

        // منع جعل الموقع أباً لنفسه أو لأحد أبنائه/أحفاده
        if ($newParentId !== null && ($newParentId === $id || $this->isDescendant($id, $newParentId))) {
          flash('location_msg', t('msg_location_own_child'), 'alert alert-danger');
          redirect(url('locations/edit', ['id' => $id]));
          return;
        }

        // إذا تغيّر الموقع الأب: تحقق من نطاق الصلاحيات
        if ($newParentId !== $oldParentId) {
          if ($newParentId !== null) {
            if (!$this->isLocationInScope($newParentId)) {
              flash('access_denied', t('msg_location_new_parent_scope'), 'alert alert-danger');
              redirect(url('locations/edit', ['id' => $id]));
              return;
            }
          } else {
            if (is_array($allowedLocs)) {
              flash('access_denied', t('msg_location_top_level_move'), 'alert alert-danger');
              redirect(url('locations/edit', ['id' => $id]));
              return;
            }
          }
        }

        $payload = [
          'id'        => $id,
          'name_ar'   => trim((string)($_POST['name_ar'] ?? '')),
          'name_en'   => trim((string)($_POST['name_en'] ?? '')),
          'type'      => trim((string)($_POST['type'] ?? 'Other')),
          'parent_id' => $newParentId,
        ];

        if ($payload['name_ar'] === '') {
          flash('location_msg', t('msg_location_name_ar_required'), 'alert alert-danger');
          redirect(url('locations/edit', ['id' => $id]));
          return;
        }

        if ($this->locationModel->update($payload)) {
          if (method_exists($this->locationModel, 'audit')) {
            $this->locationModel->audit($id, $_SESSION['user_id'] ?? null, 'update_location', json_encode($payload, JSON_UNESCAPED_UNICODE));
          }
          if (class_exists('ActionLog')) {
            ActionLog::recordDiff(
              [
                'module'      => 'assets',
                'action_type' => 'update',
                'item_id'     => $id,
                'item_name'   => 'موقع: ' . $payload['name_ar'],
                'location_id' => $id,
              ],
              $location,
              $payload,
              [
                'name_ar' => 'الاسم بالعربي',
                'name_en' => 'الاسم بالإنجليزي',
                'type'    => 'النوع',
              ]
            );
          }
          flash('location_msg', t('msg_location_updated'));
        } else {
          flash('location_msg', t('msg_location_update_error'), 'alert alert-danger');
        }

        redirect(url('locations/edit', ['id' => $id]));
        return;
      }

      // 2) حفظ الصلاحيات الفرعية على مستوى الموقع
      if (isset($_POST['save_permissions'])) {
        if (function_exists('requireCan')) {
          requireCan('settings.roles', 'locations/edit', ['id' => $id]);
        }

        $roles = ['manager', 'user'];
        foreach ($roles as $role) {
          $perms = [
            'can_manage'       => isset($_POST["role_{$role}_manage"]) ? 1 : 0,
            'can_add_children' => isset($_POST["role_{$role}_add"]) ? 1 : 0,
            'can_edit'         => isset($_POST["role_{$role}_edit"]) ? 1 : 0,
            'can_delete'       => isset($_POST["role_{$role}_delete"]) ? 1 : 0,
          ];
          $this->locationModel->saveRolePerms($id, $role, $perms);
        }

        $targetUser = !empty($_POST['target_user_id']) ? (int)$_POST['target_user_id'] : 0;
        if ($targetUser > 0) {
          $uPerms = [
            'can_manage'       => isset($_POST["user_manage"]) ? 1 : 0,
            'can_add_children' => isset($_POST["user_add"]) ? 1 : 0,
            'can_edit'         => isset($_POST["user_edit"]) ? 1 : 0,
            'can_delete'       => isset($_POST["user_delete"]) ? 1 : 0,
          ];
          $this->locationModel->addOrUpdateUserPerm($id, $targetUser, $uPerms);
        }

        if (!empty($_POST['remove_user_id'])) {
          $this->locationModel->removeUserPerm($id, (int)$_POST['remove_user_id']);
        }

        if (method_exists($this->locationModel, 'audit')) {
          $this->locationModel->audit($id, $_SESSION['user_id'] ?? null, 'update_permissions', 'Updated location permissions');
        }

        flash('location_msg', t('msg_location_perms_saved'));
        redirect(url('locations/edit', ['id' => $id]));
        return;
      }

      redirect(url('locations/edit', ['id' => $id]));
      return;
    }

    // GET data (edit page)
    $locations = $this->getScopedLocations();
    $children  = method_exists($this->locationModel, 'getChildren') ? $this->locationModel->getChildren($id) : [];
    $rolePerms = method_exists($this->locationModel, 'getRolePerms') ? $this->locationModel->getRolePerms($id) : [];
    $userPerms = method_exists($this->locationModel, 'getUserPerms') ? $this->locationModel->getUserPerms($id) : [];
    $users     = method_exists($this->locationModel, 'getUsersLite') ? $this->locationModel->getUsersLite() : [];
    $audit     = method_exists($this->locationModel, 'getAudit') ? $this->locationModel->getAudit($id, 20) : [];

    // قطع الغيار بالموقع
    $spareSummary = null;
    if (method_exists($this->spareModel, 'getSpareStockSummary')) {
      $spareSummary = $this->spareModel->getSpareStockSummary($id);
    } elseif (method_exists($this->locationModel, 'getSpareStockSummary')) {
      $spareSummary = $this->locationModel->getSpareStockSummary($id);
    }

    $spareStocks = [];
    if (method_exists($this->spareModel, 'getSpareStocksByLocation')) {
      $spareStocks = $this->spareModel->getSpareStocksByLocation($id);
    } elseif (method_exists($this->locationModel, 'getSpareStocksByLocation')) {
      $spareStocks = $this->locationModel->getSpareStocksByLocation($id);
    }

    // سجل الحركات
    $movements = method_exists($this->spareModel, 'getMovementsByLocation')
      ? $this->spareModel->getMovementsByLocation($id, 20)
      : [];

    // إضافة قطعة من صفحة الموقع للمستودع/المكتب بس (عقدة أو مكان مرتبط)
    $spareLocationAllowed = in_array(mb_strtolower(trim((string)($location->type ?? ''))), ['warehouse', 'office'], true);
    if (!$spareLocationAllowed && class_exists('Classroom')) {
      try {
        $spareLocationAllowed = (new Classroom())->placeByLocationId($id) !== null;
      } catch (Throwable $e) {
        $spareLocationAllowed = false;
      }
    }

    $data = [
      'spare_location_allowed' => $spareLocationAllowed,
      'id'           => $location->id,
      'name_ar'      => $location->name_ar,
      'name_en'      => $location->name_en,
      'type'         => $location->type,
      'parent_id'    => $location->parent_id,
      'locations'    => $locations,
      'children'     => $children,
      'rolePerms'    => $rolePerms,
      'userPerms'    => $userPerms,
      'users'        => $users,
      'audit'        => $audit,
      'spareSummary' => $spareSummary,
      'spareStocks'  => $spareStocks,
      'movements'    => $movements,
    ];

    $this->view('locations/edit', $data);
  }

  public function delete($id = null)
  {
    if (function_exists('requireCan')) {
      requireCan('locations.delete', 'locations/index');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      flash('location_msg', t('msg_asset_invalid_delete_request'), 'alert alert-danger');
      redirect(url('locations/index'));
      return;
    }

    if (function_exists('verify_csrf')) {
      verify_csrf(url('locations/index'));
    }

    if (empty($id)) {
      $id = $_POST['id']
         ?? $_POST['location_id']
         ?? $_GET['id']
         ?? $_GET['location_id']
         ?? 0;
    }
    $id = (int)$id;

    if ($id <= 0) {
      flash('location_msg', t('msg_location_invalid_id'), 'alert alert-danger');
      redirect(url('locations/index'));
      return;
    }

    if (!$this->isLocationInScope($id)) {
      flash('access_denied', t('msg_location_out_of_scope'), 'alert alert-danger');
      redirect(url('locations/index'));
      return;
    }

    $loc = $this->locationModel->getLocationById($id);

    // عقدة مستودع/مكتب مربوطة بسجل مكان: حذف العقدة وحدها ما يكفي،
    // المزامنة بترجعها. نحذف سجل المكان وروابطه وعقدته بمعاملة وحدة،
    // وبصلاحية حذف المستودعات والمكاتب فوق صلاحية حذف المواقع.
    if ($loc && in_array(trim((string)($loc->type ?? '')), ['Warehouse', 'Office'], true)
        && class_exists('Classroom')) {
      $roomModel = new Classroom();
      $place = $roomModel->placeByLocationId($id);
      if ($place) {
        if (!function_exists('can') || !can('warehouses_offices.delete')) {
          flash('access_denied', t('msg_places_delete_no_permission'), 'alert alert-danger');
          redirect(url('locations/index'));
          return;
        }
        $result = $roomModel->deleteWithLinks((int)$place->id, Classroom::WAREHOUSE_OFFICE_TYPES);
        if (!empty($result['ok'])) {
          if (method_exists($this->locationModel, 'audit')) {
            $this->locationModel->audit($id, $_SESSION['user_id'] ?? null, 'delete_location', 'Deleted with place');
          }
          if (class_exists('ActionLog')) {
            ActionLog::record([
              'module'      => 'warehouses_offices',
              'action_type' => 'delete',
              'item_id'     => (int)$place->id,
              'item_name'   => (string)$place->name,
              'note'        => 'حذف ' . Classroom::placeTypeLabel((string)$place->place_type)
                . ' وعناصره وفك روابطه من صفحة المواقع'
                . (!empty($result['location_deleted']) ? ' — وتم حذف موقعه معه' : ' — وتم الإبقاء على موقعه لارتباطه بعناصر أخرى'),
            ]);
          }
          flash('location_msg', t(!empty($result['location_deleted'])
            ? 'msg_places_deleted' : 'msg_places_deleted_location_kept'));
        } elseif (($result['reason'] ?? '') === 'future_bookings') {
          flash('location_msg', t('msg_places_delete_future_bookings', [
            'count' => (int)($result['count'] ?? 0),
          ]), 'alert alert-danger');
        } else {
          flash('location_msg', t('msg_places_delete_failed'), 'alert alert-danger');
        }
        redirect(url('locations/index'));
        return;
      }
    }

    if ($this->locationModel->delete($id)) {
      if (method_exists($this->locationModel, 'audit')) {
        $this->locationModel->audit($id, $_SESSION['user_id'] ?? null, 'delete_location', 'Deleted');
      }
      if (class_exists('ActionLog')) {
        ActionLog::record([
          'module'      => 'assets',
          'action_type' => 'delete',
          'item_id'     => $id,
          'item_name'   => 'موقع: ' . ($loc->name_ar ?? "#{$id}"),
          'note'        => 'تم حذف الموقع من النظام',
        ]);
      }
      flash('location_msg', t('msg_location_deleted'));
    } else {
      flash('location_msg', t('msg_location_delete_failed'), 'alert alert-danger');
    }

    redirect(url('locations/index'));
  }


  /**
   * تنظيف قاعة مكررة لمعمل عملية حذف ودمج عبر أقسام، فلا تكفي
   * صلاحية قسم واحد: يلزم مواقع وقاعات ومعامل ومستودعات، وخارج
   * معاينة حساب آخر. النطاق المحدد يقيّد المرشحين بمواقعه.
   */
  private function canCleanupDuplicatePlaces(): bool
  {
    if (!empty($_SESSION['impersonator']) || !function_exists('can')) {
      return function_exists('isSuperAdmin') && isSuperAdmin()
        && empty($_SESSION['impersonator']);
    }
    foreach (['locations.edit', 'locations.delete',
              'classrooms.edit', 'classrooms.delete',
              'labs.create', 'labs.edit',
              'warehouses_offices.create', 'warehouses_offices.edit'] as $permission) {
      if (!can($permission)) return false;
    }
    return true;
  }

  public function cleanupDuplicates()
  {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('locations/index') . '#duplicatePlacesCleanup');
      return;
    }
    if (function_exists('verify_csrf')) verify_csrf(url('locations/index'));
    if (!$this->canCleanupDuplicatePlaces()) {
      flash('access_denied', t('locations_cleanup_no_permission'), 'alert alert-danger');
      redirect(url('locations/index'));
      return;
    }
    $reviewActions = [];
    foreach ((array)($_POST['review_action'] ?? []) as $roomId => $action) {
      $action = strtolower(trim((string)$action));
      if (in_array($action, ['keep', 'classroom', 'lab', 'warehouse', 'office'], true)) {
        $reviewActions[(int)$roomId] = $action;
      }
    }
    try {
      $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
      $allowedIds = null;
      if (is_array($allowed)) {
        $allowedIds = array_map(
          fn($l) => (int)($l->id ?? 0), $this->getScopedLocations());
      }
      $stats = $this->locationModel->cleanupDuplicatePlaces(
        $reviewActions,
        trim((string)($_POST['fingerprint'] ?? '')),
        !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        $allowedIds
      );
      if (class_exists('ActionLog')) {
        ActionLog::record([
          'module' => 'locations',
          'action_type' => 'cleanup',
          'item_id' => 0,
          'item_name' => 'تنظيف أماكن مكررة',
          'note' => 'دمج ' . (int)$stats['merged_duplicates'] . ' قاعة مكررة بمعاملها، '
            . 'وأعاد تصنيف ' . (int)$stats['reclassified'] . ' مستودع/مكتب، '
            . 'وحوّل ' . (int)$stats['converted_review'] . ' مكان مراجعة، '
            . 'وأبقى ' . (int)$stats['kept_review'] . ' للمراجعة، '
            . 'وتوقف عند ' . (int)$stats['blocked'] . ' محظور',
          'after_data' => $stats,
        ]);
      }
      flash('location_msg', t('locations_cleanup_done', [
        'merged' => (int)$stats['merged_duplicates'],
        'reclassified' => (int)$stats['reclassified'],
        'converted' => (int)$stats['converted_review'],
        'kept' => (int)$stats['kept_review'],
        'blocked' => (int)$stats['blocked'],
      ]));
    } catch (Throwable $e) {
      error_log('[LocationsController::cleanupDuplicates] ' . $e->getMessage());
      flash('location_msg', t($e->getMessage() === 'stale_preview'
        ? 'locations_cleanup_stale' : 'locations_cleanup_failed'), 'alert alert-danger');
    }
    redirect(url('locations/index'));
  }

  private function canMergeLocations(): bool
  {
    if (!function_exists('can')) return function_exists('isSuperAdmin') && isSuperAdmin();
    return can('locations.edit') && can('locations.delete');
  }

  private function guardMergePair(int $sourceId, int $targetId): bool
  {
    if (!$this->canMergeLocations()) {
      flash('access_denied', t('locations_merge_no_permission'), 'alert alert-danger');
      redirect(url('locations/index'));
      return false;
    }
    if (!$this->isLocationInScope($sourceId) || !$this->isLocationInScope($targetId)) {
      flash('access_denied', t('msg_location_out_of_scope'), 'alert alert-danger');
      redirect(url('locations/index'));
      return false;
    }
    if (function_exists('canManageLocation')
        && (!canManageLocation($sourceId, 'delete') || !canManageLocation($targetId, 'edit'))) {
      flash('access_denied', t('locations_merge_no_permission'), 'alert alert-danger');
      redirect(url('locations/index'));
      return false;
    }
    // دمج يمس مستودعات/مكاتب (نقل/دمج/حذف سجلاتها) يحتاج صلاحيتها
    // فوق صلاحية المواقع، فدور مخصص بالمواقع بس ما يدمجها من وراها
    if ($this->locationModel->mergeInvolvesWarehousesOffices($sourceId, $targetId)
        && (!function_exists('can') || !can('warehouses_offices.edit')
            || !can('warehouses_offices.delete'))) {
      flash('access_denied', t('locations_merge_no_wo_permission'), 'alert alert-danger');
      redirect(url('locations/index'));
      return false;
    }
    return true;
  }

  private function mergeErrorMessage(Throwable $e): string
  {
    return match ($e->getMessage()) {
      'same' => t('locations_merge_same'),
      'ancestor' => t('locations_merge_ancestor'),
      'not_found' => t('msg_location_not_found'),
      'stale_preview' => t('locations_merge_stale'),
      default => t('locations_merge_failed'),
    };
  }

  public function mergePreview()
  {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('locations/index') . '#mergeLocations');
      return;
    }
    if (function_exists('verify_csrf')) verify_csrf(url('locations/index'));
    $sourceId = (int)($_POST['source_id'] ?? 0);
    $targetId = (int)($_POST['target_id'] ?? 0);
    if (!$this->guardMergePair($sourceId, $targetId)) return;
    try {
      $preview = $this->locationModel->mergePreview($sourceId, $targetId);
    } catch (Throwable $e) {
      flash('location_msg', $this->mergeErrorMessage($e), 'alert alert-danger');
      redirect(url('locations/index') . '#mergeLocations');
      return;
    }
    $this->view('locations/merge', [
      'preview' => $preview,
      'source_id' => $sourceId,
      'target_id' => $targetId,
    ]);
  }

  public function mergeConfirm()
  {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('locations/index') . '#mergeLocations');
      return;
    }
    if (function_exists('verify_csrf')) verify_csrf(url('locations/index'));
    $sourceId = (int)($_POST['source_id'] ?? 0);
    $targetId = (int)($_POST['target_id'] ?? 0);
    if (!$this->guardMergePair($sourceId, $targetId)) return;
    try {
      // توسيع النطاق ما يمر بصمت: لو المعاينة فيها نطاقات بتنتقل
      // لشجرة الهدف القائمة، التأكيد يحتاج إقراراً صريحاً منها
      $preview = $this->locationModel->mergePreview($sourceId, $targetId);
      $widening = $preview['scope_widening'] ?? [];
      if (((int)($widening['users'] ?? 0) > 0 || (int)($widening['roles'] ?? 0) > 0)
          && empty($_POST['scope_widening_ack'])) {
        flash('access_denied', t('locations_merge_scope_ack_required'), 'alert alert-danger');
        redirect(url('locations/index') . '#mergeLocations');
        return;
      }
      $stats = $this->locationModel->mergeLocations(
        $sourceId,
        $targetId,
        !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        trim((string)($_POST['fingerprint'] ?? ''))
      );
      flash('location_msg', t('locations_merge_done', [
        'source' => (string)($stats['source_name'] ?? ''),
        'target' => (string)($stats['target_name'] ?? ''),
      ]));
    } catch (Throwable $e) {
      error_log('[LocationsController::mergeConfirm] ' . $e->getMessage());
      flash('location_msg', $this->mergeErrorMessage($e), 'alert alert-danger');
    }
    redirect(url('locations/index'));
  }

  /**
   * التحقق مما إذا كان $candidateParentId هو أحد أبناء/أحفاد $locationId
   * لمنع الحلقات المفرغة في الشجرة
   */
  private function isDescendant(int $locationId, int $candidateParentId): bool
  {
    if ($locationId <= 0 || $candidateParentId <= 0) {
      return false;
    }

    $all       = $this->locationModel->getAll();
    $parentMap = [];
    foreach ($all as $loc) {
      $parentMap[(int)$loc->id] = (int)($loc->parent_id ?? 0);
    }

    $current = $candidateParentId;
    $guard   = 0;
    while ($current > 0 && $guard < 50) {
      if ($current === $locationId) {
        return true;
      }
      $current = $parentMap[$current] ?? 0;
      $guard++;
    }

    return false;
  }
}