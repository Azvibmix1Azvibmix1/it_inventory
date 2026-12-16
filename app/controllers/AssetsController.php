<?php

if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
  require_once APPROOT . '/models/ActionLog.php';
}

class AssetsController extends Controller
{
  private $assetLogModel;
  private $assetModel;
  private $userModel;
  private $locationModel;
  private $specModel;
  private $specModelTried = false;

  public function __construct()
  {
    if (function_exists('requireLogin')) {
      requireLogin();
    } elseif (function_exists('isLoggedIn') && !isLoggedIn()) {
      redirect('index.php?page=login');
      return;
    }

    $this->assetModel    = $this->model('Asset');
    $this->userModel     = $this->model('User');
    $this->locationModel = $this->model('Location');

    $this->assetLogModel = null;
    if (defined('APPROOT') && file_exists(APPROOT . '/models/AssetLog.php')) {
      $this->assetLogModel = $this->model('AssetLog');
    }
  }

  public function index()
  {
    requireCan('assets.view', 'dashboard/index');

    // بحث موحّد: نفس الكلمة تبحث بالأجهزة والأنواع معاً (q أو cq)
    $q               = trim((string)($_GET['q'] ?? ($_GET['cq'] ?? '')));
    $status          = trim($_GET['status'] ?? '');
    $type            = trim($_GET['type'] ?? '');
    $locationId      = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;
    $includeChildren = !empty($_GET['include_children']) ? 1 : 0;

    $filters = [
      'location_id'      => $locationId,
      'q'                => $q,
      'status'           => $status,
      'type'             => $type,
      'include_children' => $includeChildren,
    ];

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    // المواقع المسموحة للمستخدم (مع توابعها)
    $allowedLocationIds = $this->getAllowedLocationIdsForAssets();
    if (is_array($allowedLocationIds)) {
      $allowedLocationIds = $this->expandIdsWithDescendants($allowedLocationIds, $childrenMap);
    }

    // فلتر "يشمل التوابع"
    if ($locationId > 0 && $includeChildren === 1) {
      $desc = $this->getDescendants($locationId, $childrenMap);
      $filters['location_ids'] = array_values(array_unique(array_merge([$locationId], $desc)));
    }

    // قائمة المواقع للفلتر حسب صلاحية المستخدم
    $locationsForUser = $locationsAll;
    if (is_array($allowedLocationIds)) {
      $locationsForUser = array_values(array_filter($locationsAll, function ($loc) use ($allowedLocationIds) {
        return in_array((int)$loc->id, $allowedLocationIds, true);
      }));
    }

    // جلب الأجهزة مع تطبيق صلاحيات المواقع والعهدة (محمي: خطأ DB لا يطيّح الصفحة)
    $assets = [];
    try {
      $assets = method_exists($this->assetModel, 'getAssetsFiltered')
        ? (array)$this->assetModel->getAssetsFiltered($filters, $allowedLocationIds)
        : [];
    } catch (Throwable $e) {
      error_log('[AssetsController::index assets] ' . $e->getMessage());
      $assets = [];
    }

    // لو فلتر على موقع غير مسموح به -> صفّر النتائج
    if ($locationId > 0 && is_array($allowedLocationIds) && !in_array($locationId, $allowedLocationIds, true)) {
      $assets = [];
    }

    // فلترة إضافية للحالة والنوع
    if ($status !== '') {
      $assets = array_values(array_filter($assets, fn($a) => ($a->status ?? '') === $status));
    }
    if ($type !== '') {
      $assets = array_values(array_filter($assets, fn($a) => ($a->type ?? '') === $type));
    }

    $canCreate = !function_exists('can') || can('assets.create');

    // تبويب كتالوج المواصفات (?view=catalog) داخل نفس الصفحة
    $viewMode  = ((($_GET['view'] ?? '') === 'catalog') && (!function_exists('can') || can('device_types.view'))) ? 'catalog' : 'list';
    $catalogQ  = trim((string)($_GET['cq'] ?? ($_GET['q'] ?? '')));
    $catalogFilters = $this->catalogFiltersFromRequest();
    $specs     = [];
    $tierSummary = [];
    $similarGroups = [];
    $catalogPresets = [];
    $specOptions = ['brand' => [], 'ram' => [], 'os' => [], 'campus' => []];
    $specsOk   = false;
    $specsTotal = 0;
    $specsMatch = 0;
    $specAssets = [];
    $allSpecs = [];
    $canViewSpec = !function_exists('can') || can('device_types.view');
    if ($canViewSpec) {
      if ($viewMode === 'catalog') {
        // مزامنة بطاقات مجموعات المعامل أولاً (محمية: لا تكسر الصفحة أبداً)
        $this->syncSpecCatalog();
      }
      $allSpecs = $this->loadSpecs('');
      $specsTotal = count($allSpecs);
      // عدّاد التبويب يطابق النتائج المعروضة فعلاً بكل الفلاتر النشطة
      $specsMatch = count($this->filterSpecs($allSpecs, $catalogFilters));
      $specsOk = $this->deviceSpecModel() !== null;
    }
    if ($viewMode === 'catalog') {
      $specOptions = $this->specFilterOptions($allSpecs);
      if (!function_exists('can') || can('device_types.edit')) {
        $specModel = $this->deviceSpecModel();
        if ($specModel && method_exists($specModel, 'similarGroups')) {
          try { $similarGroups = $specModel->similarGroups($allSpecs); } catch (Throwable $e) { $similarGroups = []; }
        }
      }
      $specs   = $this->filterSpecs($allSpecs, $catalogFilters);
      $catalogPresets = $this->loadCatalogPresets();
      // الأجهزة الفردية لكل نوع (ضمن نطاق المستخدم) لمودال تفاصيل النوع
      $scopedAssets = [];
      try {
        $scopedAssets = method_exists($this->assetModel, 'getAssetsFiltered')
          ? (array)$this->assetModel->getAssetsFiltered([], $allowedLocationIds) : [];
      } catch (Throwable $e) {
        error_log('[AssetsController::index specAssets] ' . $e->getMessage());
      }
      foreach ((array)$scopedAssets as $sa) {
        $sid = (int)($sa->spec_id ?? 0);
        if ($sid <= 0) continue;
        $specAssets[$sid][] = [
          'id' => (int)($sa->id ?? 0),
          'tag' => (string)($sa->asset_tag ?? ''),
          'serial' => (string)($sa->serial_no ?? ''),
          'location' => (string)($sa->location_name ?? ''),
          'assigned' => (string)($sa->assigned_name ?? ''),
          'status' => (string)($sa->status ?? ''),
        ];
      }
      $specModel = $this->deviceSpecModel();
      if ($specModel && method_exists($specModel, 'tierSummary')) {
        try { $tierSummary = $specModel->tierSummary($allSpecs); } catch (Throwable $e) { $tierSummary = []; }
      }
    }

    $data = [
      'assets'        => $assets,
      'locations'     => $locationsForUser,
      'filters'       => $filters,
      'q'             => $q,
      'status'        => $status,
      'type'          => $type,
      'location_id'   => $locationId,
      'can_add_asset' => $canCreate && ($this->canAddAssetsAnywhere() || $this->userHasAnyAddableLocation($childrenMap)),
      'view_mode'     => $viewMode,
      'specs'         => $specs,
      'catalog_q'     => $catalogQ,
      'catalog_filters' => $catalogFilters,
      'spec_options'  => $specOptions,
      'specs_available' => $specsOk,
      'can_view_spec'   => !function_exists('can') || can('device_types.view'),
      'can_create_spec' => !function_exists('can') || can('device_types.create'),
      'can_edit_spec'   => !function_exists('can') || can('device_types.edit'),
      'can_delete_spec' => !function_exists('can') || can('device_types.delete'),
      'similar_groups'  => $similarGroups,
      'tier_summary'    => $tierSummary,
      'catalog_presets' => $catalogPresets,
      'assets_total'    => count($assets),
      'specs_total'     => $specsTotal,
      'specs_match'     => $specsMatch,
      'spec_assets'     => $specAssets,
      'shared_q'        => $q,
    ];

    $this->view('assets/index', $data);
  }

  public function add()
  {
    requireCan('assets.create', 'assets/index');

    $canAssignCustody = $this->userCanAssignCustody();

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    // المواقع المسموح الإضافة عليها (مع توابعها)
    $addableLocationIds = $this->getAddableLocationIdsForUser();
    if (is_array($addableLocationIds)) {
      $addableLocationIds = $this->expandIdsWithDescendants($addableLocationIds, $childrenMap);
    }

    $locationsForAdd = $locationsAll;
    if (is_array($addableLocationIds)) {
      $locationsForAdd = array_values(array_filter($locationsAll, function ($loc) use ($addableLocationIds) {
        return in_array((int)$loc->id, $addableLocationIds, true);
      }));
    }

    $users_list = [];
    if ($canAssignCustody && method_exists($this->userModel, 'getUsers')) {
      $users_list = $this->userModel->getUsers();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      verify_csrf('index.php?page=assets/index');

      $rawPost = $_POST;
      $_POST = filter_input_array(INPUT_POST, [
        'serial_no'       => FILTER_UNSAFE_RAW,
        'mac_address'     => FILTER_UNSAFE_RAW,
        'host_name'       => FILTER_UNSAFE_RAW,
        'brand'           => FILTER_UNSAFE_RAW,
        'model'           => FILTER_UNSAFE_RAW,
        'type'            => FILTER_UNSAFE_RAW,
        'status'          => FILTER_UNSAFE_RAW,
        'purchase_date'   => FILTER_UNSAFE_RAW,
        'warranty_expiry' => FILTER_UNSAFE_RAW,
        'notes'           => FILTER_UNSAFE_RAW,
        'location_id'     => FILTER_VALIDATE_INT,
        'assigned_to'     => FILTER_VALIDATE_INT,
      ]);

      $locationId = !empty($_POST['location_id']) ? (int)$_POST['location_id'] : 0;

      if (!$this->canAddAssetToLocation($locationId, $childrenMap, $parentMap)) {
        flash('asset_msg', t('msg_asset_no_perm_add_location'), 'alert alert-danger');
        redirect('index.php?page=assets/index');
        return;
      }

      $assignedTo = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : 0;
      if (!$canAssignCustody) {
        $assignedTo = (int)($_SESSION['user_id'] ?? 0);
      }

      $data = [
        'mac_address'        => trim((string)($_POST['mac_address'] ?? '')),
        'host_name'          => trim((string)($_POST['host_name'] ?? '')),
        'serial_no'          => trim((string)($_POST['serial_no'] ?? ($_POST['serial'] ?? ''))),
        'brand'              => trim((string)($_POST['brand'] ?? '')),
        'model'              => trim((string)($_POST['model'] ?? '')),
        'type'               => trim((string)($_POST['type'] ?? '')),
        'purchase_date'      => !empty($_POST['purchase_date']) ? $_POST['purchase_date'] : null,
        'warranty_expiry'    => !empty($_POST['warranty_expiry']) ? $_POST['warranty_expiry'] : null,
        'status'             => $_POST['status'] ?? 'Active',
        'location_id'        => $locationId > 0 ? $locationId : null,
        'assigned_to'        => $assignedTo > 0 ? $assignedTo : null,
        'notes'              => isset($_POST['notes']) ? trim((string)$_POST['notes']) : null,
        'created_by'         => !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        'users_list'         => $users_list,
        'locations'          => $locationsForAdd,
        'can_assign_custody' => $canAssignCustody,
        'asset_err'          => '',
      ];

      // ربط بطاقة الكتالوج + المواصفات الخاصة بهذا الجهاز (overrides)
      $this->resolveSpecForAsset($data, $rawPost);
      $data['specs'] = $this->loadSpecs('');

      if (empty($data['type']) || empty($locationId)) {
        $data['asset_err'] = t('msg_asset_fill_basic');
      }

      if (!empty($data['asset_err'])) {
        $this->view('assets/add', $data);
        return;
      }

      // MAC normalize + validate + duplicate
      $mac = strtoupper(str_replace([' ', ':'], ['', '-'], trim((string)($data['mac_address'] ?? ''))));

      if ($mac !== '' && !preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $mac)) {
        $data['mac_err']   = t('msg_asset_mac_format');
        $data['asset_err'] = t('msg_check_input');
      } else {
        $data['mac_address'] = $mac;
        if ($mac !== '' && $this->assetModel->macExists($mac)) {
          $data['mac_err']   = t('msg_asset_mac_duplicate');
          $data['asset_err'] = t('msg_check_input');
        }
      }

      if (!empty($data['asset_err'])) {
        $this->view('assets/add', $data);
        return;
      }

      if (empty($data['asset_tag'])) {
        $data['asset_tag'] = $this->generateUniqueAssetTag();
      }

      for ($try = 0; $try < 5; $try++) {
        try {
          if ($try > 0) {
            $data['asset_tag'] = $this->generateUniqueAssetTag();
          }

          $newId = $this->assetModel->add($data);
          if ($newId) {
            $created  = $this->assetModel->getAssetById((int)$newId);
            $finalTag = $created->asset_tag ?? ($data['asset_tag'] ?? '');

            $details = "إضافة جهاز | Tag={$finalTag} | Type={$data['type']} | LocationID={$locationId}";
            $this->logAssetAction((int)$newId, 'create', $details);

            redirect('index.php?page=assets/show&id=' . (int)$newId);
            return;
          }

          $data['asset_err'] = t('msg_asset_add_db_error');
          $this->view('assets/add', $data);
          return;
        } catch (Throwable $e) {
          $msg = $e->getMessage();
          if (stripos($msg, 'Duplicate entry') !== false && stripos($msg, 'asset_tag') !== false) {
            continue;
          }
          throw $e;
        }
      }

      $data['asset_err'] = t('msg_asset_tag_failed');
      $this->view('assets/add', $data);
      return;
    }

    // GET: يولّد Tag جاهز للفورم — ومع ?spec_id= تتعبأ المواصفات من النوع
    $prefillSpec = null;
    $prefillSpecId = isset($_GET['spec_id']) ? (int)$_GET['spec_id'] : 0;
    if ($prefillSpecId > 0) {
      $sm = $this->deviceSpecModel();
      if ($sm && method_exists($sm, 'getById')) {
        try { $prefillSpec = $sm->getById($prefillSpecId); } catch (Throwable $e) { $prefillSpec = null; }
      }
      if (!$prefillSpec) $prefillSpecId = 0;
    }
    $data = [
      'asset_tag'          => $this->generateUniqueAssetTag(),
      'serial_no'          => '',
      'brand'              => $prefillSpec ? (string)($prefillSpec->brand ?? '') : '',
      'model'              => $prefillSpec ? (string)($prefillSpec->name ?? '') : '',
      'type'               => $prefillSpec ? ((string)($prefillSpec->type ?? '') !== '' ? (string)$prefillSpec->type : 'Desktop') : '',
      'location_id'        => '',
      'assigned_to'        => '',
      'users_list'         => $users_list,
      'locations'          => $locationsForAdd,
      'can_assign_custody' => $canAssignCustody,
      'asset_err'          => '',
      'specs'              => $this->loadSpecs(''),
      'spec_id'            => $prefillSpecId > 0 ? $prefillSpecId : '',
      'cpu' => $prefillSpec ? (string)($prefillSpec->cpu ?? '') : '',
      'gpu' => $prefillSpec ? (string)($prefillSpec->gpu ?? '') : '',
      'ram' => $prefillSpec ? (string)($prefillSpec->ram ?? '') : '',
      'storage' => $prefillSpec ? (string)($prefillSpec->storage ?? '') : '',
      'psu' => $prefillSpec ? (string)($prefillSpec->psu ?? '') : '',
      'os' => $prefillSpec ? (string)($prefillSpec->os ?? '') : '',
      'network' => $prefillSpec ? (string)($prefillSpec->network ?? '') : '',
    ];

    $this->view('assets/add', $data);
  }

  public function show($id = null)
  {
    requireCan('assets.view', 'dashboard/index');

    if (empty($id)) {
      $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    }
    $assetId = (int)$id;

    if ($assetId <= 0) {
      flash('asset_msg', t('msg_asset_invalid_id'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
    if (!$asset) {
      flash('asset_msg', t('msg_asset_not_found'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    // التحقق من نطاق المواقع والعهدة على مستوى السجل
    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', t('msg_asset_no_perm_view'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $assignedName = (string)($asset->assigned_name ?? '');
    $assignedId   = (int)($asset->assigned_to ?? 0);

    if ($assignedName === '' && $assignedId > 0) {
      if (method_exists($this->userModel, 'getUserById')) {
        $u = $this->userModel->getUserById($assignedId);
        $assignedName = $u->name ?? ($u->username ?? ($u->email ?? ''));
      } elseif (method_exists($this->userModel, 'getUsers')) {
        foreach ($this->userModel->getUsers() as $uu) {
          if ((int)($uu->id ?? 0) === $assignedId) {
            $assignedName = $uu->name ?? ($uu->username ?? ($uu->email ?? ''));
            break;
          }
        }
      }
    }

    // رابط كامل للـ QR
    $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    $baseUrl  = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $basePath;
    $qrUrl    = $baseUrl . '/index.php?page=assets/show&id=' . (int)$assetId;

    $logs = [];
    if ($this->assetLogModel && method_exists($this->assetLogModel, 'getByAsset')) {
      $logs = $this->assetLogModel->getByAsset($assetId, 30);
    }

    $canAssignCustody = $this->userCanAssignCustody();
    $users = [];
    if ($canAssignCustody && method_exists($this->userModel, 'getUsers')) {
      $users = $this->userModel->getUsers();
    }

    $data = [
      'asset'        => $asset,
      'qrUrl'        => $qrUrl,
      'users'        => $users,
      'logs'         => $logs,
      'assignedName' => $assignedName,
    ];

    $this->view('assets/show', $data);
  }

  public function edit($id = null)
  {
    requireCan('assets.edit', 'assets/index');

    if (empty($id)) {
      $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    }
    $assetId = (int)$id;

    if ($assetId <= 0) {
      redirect('index.php?page=assets/index');
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
    if (!$asset) {
      flash('asset_msg', t('msg_asset_not_found'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    // التحقق من أحقية الوصول لهذا الجهاز ضمن النطاق
    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', t('msg_asset_no_perm_edit'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $canAssignCustody = $this->userCanAssignCustody();

    $addableLocationIds = $this->getAddableLocationIdsForUser();
    if (is_array($addableLocationIds)) {
      $addableLocationIds = $this->expandIdsWithDescendants($addableLocationIds, $childrenMap);
    }

    $locationsForEdit = $locationsAll;
    if (is_array($addableLocationIds)) {
      $locationsForEdit = array_values(array_filter($locationsAll, function ($loc) use ($addableLocationIds) {
        return in_array((int)$loc->id, $addableLocationIds, true);
      }));
    }

    $users_list = [];
    if ($canAssignCustody && method_exists($this->userModel, 'getUsers')) {
      $users_list = $this->userModel->getUsers();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      verify_csrf('index.php?page=assets/index');

      $rawPost = $_POST;
      $_POST = filter_input_array(INPUT_POST, [
        'asset_tag'       => FILTER_UNSAFE_RAW,
        'serial_no'       => FILTER_UNSAFE_RAW,
        'mac_address'     => FILTER_UNSAFE_RAW,
        'host_name'       => FILTER_UNSAFE_RAW,
        'brand'           => FILTER_UNSAFE_RAW,
        'model'           => FILTER_UNSAFE_RAW,
        'type'            => FILTER_UNSAFE_RAW,
        'status'          => FILTER_UNSAFE_RAW,
        'purchase_date'   => FILTER_UNSAFE_RAW,
        'warranty_expiry' => FILTER_UNSAFE_RAW,
        'notes'           => FILTER_UNSAFE_RAW,
        'location_id'     => FILTER_VALIDATE_INT,
        'assigned_to'     => FILTER_VALIDATE_INT,
      ]);

      $newLocationId = !empty($_POST['location_id']) ? (int)$_POST['location_id'] : 0;

      if (!$this->canAddAssetToLocation($newLocationId, $childrenMap, $parentMap)) {
        flash('asset_msg', t('msg_asset_no_perm_move_location'), 'alert alert-danger');
        redirect('index.php?page=assets/edit&id=' . $assetId);
        return;
      }

      if ($canAssignCustody) {
        $assignedTo = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : 0;
      } else {
        $assignedTo = (int)($asset->assigned_to ?? 0);
      }

      $postedTag = trim((string)($_POST['asset_tag'] ?? ''));
      $data = [
        'id'              => $assetId,
        'asset_tag'       => $postedTag !== '' ? $postedTag : (string)($asset->asset_tag ?? ''),
        'serial_no'       => array_key_exists('serial_no', $rawPost) ? trim((string)$_POST['serial_no']) : (string)($asset->serial_no ?? ''),
        'mac_address'     => array_key_exists('mac_address', $rawPost) ? trim((string)$_POST['mac_address']) : (string)($asset->mac_address ?? ''),
        'host_name'       => array_key_exists('host_name', $rawPost) ? trim((string)$_POST['host_name']) : (string)($asset->host_name ?? ''),
        'brand'           => array_key_exists('brand', $rawPost) ? trim((string)$_POST['brand']) : (string)($asset->brand ?? ''),
        'model'           => array_key_exists('model', $rawPost) ? trim((string)$_POST['model']) : (string)($asset->model ?? ''),
        'type'            => array_key_exists('type', $rawPost) ? trim((string)$_POST['type']) : (string)($asset->type ?? ''),
        'purchase_date'   => array_key_exists('purchase_date', $rawPost) ? (!empty($_POST['purchase_date']) ? $_POST['purchase_date'] : null) : ($asset->purchase_date ?? null),
        'warranty_expiry' => array_key_exists('warranty_expiry', $rawPost) ? (!empty($_POST['warranty_expiry']) ? $_POST['warranty_expiry'] : null) : ($asset->warranty_expiry ?? null),
        'notes'           => array_key_exists('notes', $rawPost) ? trim((string)$_POST['notes']) : ($asset->notes ?? null),
        'location_id'     => $newLocationId > 0 ? $newLocationId : null,
        'assigned_to'     => $assignedTo > 0 ? $assignedTo : null,
        'status'          => trim((string)($_POST['status'] ?? ($asset->status ?? 'Active'))),
      ];

      // ربط بطاقة الكتالوج + المواصفات الخاصة (overrides) مع الحفاظ على الرابط الحالي
      if (!array_key_exists('spec_id', $rawPost)) {
        $rawPost['spec_id'] = $asset->spec_id ?? '';
        foreach (['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $sf) {
          if (!array_key_exists($sf, $rawPost)) $rawPost[$sf] = $asset->$sf ?? '';
        }
      }
      $this->resolveSpecForAsset($data, $rawPost);

      if ($this->assetModel->update($data)) {
        $oldLoc    = (int)($asset->location_id ?? 0);
        $newLoc    = (int)($data['location_id'] ?? 0);
        $oldStatus = trim((string)($asset->status ?? ''));
        $newStatus = trim((string)($data['status'] ?? ''));

        $action  = 'update';
        $details = $this->buildAssetUpdateDetails($asset, $data, $locationsAll);

        if ($oldLoc !== $newLoc) {
          $action = 'transfer';
        } elseif ($oldStatus !== $newStatus) {
          $action = 'status';
        }

        if ($this->assetLogModel && method_exists($this->assetLogModel, 'add')) {
          $uid = (int)($_SESSION['user_id'] ?? 0);
          try {
            $this->assetLogModel->add((int)$assetId, $uid > 0 ? $uid : null, $action, $details);
          } catch (Throwable $e) {
          }
        }

        if (class_exists('ActionLog')) {
          $locMap = [];
          foreach ($locationsAll as $l) {
            $locMap[(int)$l->id] = (string)($l->name_ar ?? $l->name ?? ('موقع#' . $l->id));
          }

          $tagStr   = trim((string)($data['asset_tag'] ?? ''));
          $baseName = trim(($data['brand'] ?? '') . ' ' . ($data['model'] ?? '')) ?: ($data['type'] ?? "جهاز #{$assetId}");
          $itemName = $tagStr !== '' ? "{$baseName} [{$tagStr}]" : $baseName;

          ActionLog::recordDiff(
            [
              'module'        => 'assets',
              'action_type'   => ($oldLoc !== $newLoc) ? 'transfer' : 'update',
              'item_id'       => $assetId,
              'item_name'     => $itemName,
              'location_id'   => $newLoc > 0 ? $newLoc : null,
              'location_name' => $locMap[$newLoc] ?? null,
            ],
            $asset,
            $data,
            [
              'type'        => 'النوع',
              'brand'       => 'الماركة',
              'model'       => 'الموديل',
              'serial_no'   => 'الرقم التسلسلي',
              'status'      => 'الحالة',
              'location_id' => 'الموقع',
              'assigned_to' => 'رقم المستلم',
            ],
            ['location_id' => $locMap]
          );
        }

        flash('asset_msg', t('msg_asset_updated'));
        redirect('index.php?page=assets/index');
        return;
      } else {
        die('خطأ في التعديل');
      }
    }

    $data = [
      'id'                 => $assetId,
      'asset_tag'          => $asset->asset_tag ?? '',
      'serial_no'          => $asset->serial_no ?? '',
      'mac_address'        => $asset->mac_address ?? '',
      'host_name'          => $asset->host_name ?? '',
      'brand'              => $asset->brand ?? '',
      'model'              => $asset->model ?? '',
      'type'               => $asset->type ?? '',
      'purchase_date'      => $asset->purchase_date ?? '',
      'warranty_expiry'    => $asset->warranty_expiry ?? '',
      'notes'              => $asset->notes ?? '',
      'location_id'        => $asset->location_id ?? '',
      'assigned_to'        => $asset->assigned_to ?? '',
      'status'             => $asset->status ?? 'Active',
      'users_list'         => $users_list,
      'locations'          => $locationsForEdit,
      'can_assign_custody' => $canAssignCustody,
      'specs'              => $this->loadSpecs(''),
      'spec_id'            => $asset->spec_id ?? '',
      'cpu'     => (($asset->cpu ?? '') !== '' && ($asset->cpu ?? null) !== null) ? $asset->cpu : ($asset->spec_cpu ?? ''),
      'gpu'     => (($asset->gpu ?? '') !== '' && ($asset->gpu ?? null) !== null) ? $asset->gpu : ($asset->spec_gpu ?? ''),
      'ram'     => (($asset->ram ?? '') !== '' && ($asset->ram ?? null) !== null) ? $asset->ram : ($asset->spec_ram ?? ''),
      'storage' => (($asset->storage ?? '') !== '' && ($asset->storage ?? null) !== null) ? $asset->storage : ($asset->spec_storage ?? ''),
      'psu'     => (($asset->psu ?? '') !== '' && ($asset->psu ?? null) !== null) ? $asset->psu : ($asset->spec_psu ?? ''),
      'os'      => (($asset->os ?? '') !== '' && ($asset->os ?? null) !== null) ? $asset->os : ($asset->spec_os ?? ''),
      'network' => (($asset->network ?? '') !== '' && ($asset->network ?? null) !== null) ? $asset->network : ($asset->spec_network ?? ''),
    ];

    $this->view('assets/edit', $data);
  }

  public function delete()
  {
    requireCan('assets.delete', 'assets/index');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      flash('asset_msg', t('msg_asset_invalid_delete_request'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }
    verify_csrf('index.php?page=assets/index');

    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) {
      flash('asset_msg', t('msg_asset_invalid_id2'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($id) : null;
    if (!$asset) {
      flash('asset_msg', t('msg_asset_not_found'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', t('msg_asset_no_perm_delete'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    if ($this->assetModel->delete($id)) {
      $tag     = (string)($asset->asset_tag ?? '');
      $type    = (string)($asset->type ?? '');
      $details = "حذف جهاز نهائياً | Tag: {$tag} | النوع: {$type}";
      $this->logAssetAction((int)$id, 'delete', $details, $asset);

      flash('asset_msg', t('msg_asset_deleted'));
    } else {
      flash('asset_msg', t('msg_asset_delete_failed'), 'alert alert-danger');
    }

    redirect('index.php?page=assets/index');
  }

  public function my_assets()
  {
    requireCan('assets.view', 'dashboard/index');

    $userId   = (int)($_SESSION['user_id'] ?? 0);
    $myAssets = method_exists($this->assetModel, 'getAssetsByUserId') ? $this->assetModel->getAssetsByUserId($userId) : [];
    $data     = ['assets' => $myAssets];
    $this->view('assets/my_assets', $data);
  }

  /* =========================
   * طباعة (قائمة + ملصقات)
   * ========================= */

  public function print_list()
  {
    requireCan('assets.view', 'dashboard/index');

    $filters = [
      'location_id'      => isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0,
      'q'                => trim($_GET['q'] ?? ''),
      'include_children' => !empty($_GET['include_children']) ? 1 : 0,
    ];

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    $allowedLocationIds = $this->getAllowedLocationIdsForAssets();
    if (is_array($allowedLocationIds)) {
      $allowedLocationIds = $this->expandIdsWithDescendants($allowedLocationIds, $childrenMap);
    }

    if ($filters['location_id'] > 0 && $filters['include_children'] == 1) {
      $desc = $this->getDescendants($filters['location_id'], $childrenMap);
      $filters['location_ids'] = array_values(array_unique(array_merge([(int)$filters['location_id']], $desc)));
    }

    $assets = method_exists($this->assetModel, 'getAssetsFiltered')
      ? $this->assetModel->getAssetsFiltered($filters, $allowedLocationIds)
      : [];

    if ($filters['location_id'] > 0 && is_array($allowedLocationIds) && !in_array((int)$filters['location_id'], $allowedLocationIds, true)) {
      $assets = [];
    }

    $data = [
      'assets'  => $assets,
      'filters' => $filters,
      'mode'    => 'list',
    ];
    $this->view('assets/print', $data);
  }

  public function print_labels()
  {
    requireCan('assets.view', 'dashboard/index');

    $filters = [
      'location_id'      => isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0,
      'q'                => trim($_GET['q'] ?? ''),
      'include_children' => !empty($_GET['include_children']) ? 1 : 0,
    ];

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    $allowedLocationIds = $this->getAllowedLocationIdsForAssets();
    if (is_array($allowedLocationIds)) {
      $allowedLocationIds = $this->expandIdsWithDescendants($allowedLocationIds, $childrenMap);
    }

    if ($filters['location_id'] > 0 && $filters['include_children'] == 1) {
      $desc = $this->getDescendants($filters['location_id'], $childrenMap);
      $filters['location_ids'] = array_values(array_unique(array_merge([(int)$filters['location_id']], $desc)));
    }

    $assets = method_exists($this->assetModel, 'getAssetsFiltered')
      ? $this->assetModel->getAssetsFiltered($filters, $allowedLocationIds)
      : [];

    if ($filters['location_id'] > 0 && is_array($allowedLocationIds) && !in_array((int)$filters['location_id'], $allowedLocationIds, true)) {
      $assets = [];
    }

    $data = [
      'assets'  => $assets,
      'filters' => $filters,
      'mode'    => 'labels',
    ];
    $this->view('assets/print', $data);
  }

  public function generate_tag()
  {
    requireCan('assets.create', 'assets/index');

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['tag' => $this->generateUniqueAssetTag()]);
    exit;
  }

  public function assign()
  {
    requireCan('assets.assign', 'assets/index');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect('index.php?page=assets/index');
      return;
    }

    if (function_exists('verify_csrf') && isset($_POST['csrf_token'])) {
      verify_csrf('index.php?page=assets/index');
    }

    $assetId = (int)($_POST['asset_id'] ?? 0);
    $userId  = (int)($_POST['user_id'] ?? 0);

    if ($assetId <= 0 || $userId <= 0) {
      flash('asset_msg', t('msg_invalid_data'), 'alert alert-danger');
      redirect('index.php?page=assets/show&id=' . $assetId);
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
    if (!$asset) {
      flash('asset_msg', t('msg_asset_not_found'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', t('msg_asset_no_perm_assign'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    // تمرير جميع الحقول الحالية لمنع تصفيرها في Asset::update()
    $ok = $this->assetModel->update([
      'id'              => $assetId,
      'serial_no'       => $asset->serial_no ?? '',
      'mac_address'     => $asset->mac_address ?? '',
      'host_name'       => $asset->host_name ?? '',
      'model'           => $asset->model ?? '',
      'brand'           => $asset->brand ?? '',
      'type'            => $asset->type ?? '',
      'purchase_date'   => $asset->purchase_date ?? null,
      'warranty_expiry' => $asset->warranty_expiry ?? null,
      'status'          => $asset->status ?? 'Active',
      'location_id'     => $asset->location_id ?? null,
      'assigned_to'     => $userId,
      'notes'           => $asset->notes ?? null,
      'spec_id'         => $asset->spec_id ?? null,
      'cpu'             => $asset->cpu ?? null,
      'gpu'             => $asset->gpu ?? null,
      'ram'             => $asset->ram ?? null,
      'storage'         => $asset->storage ?? null,
      'psu'             => $asset->psu ?? null,
      'os'              => $asset->os ?? null,
      'network'         => $asset->network ?? null,
    ]);

    if ($ok) {
      $empName = $this->getUserDisplayName($userId);
      $details = "تسليم الجهاز للموظف: {$empName} | AssetID={$assetId} | UserID={$userId}";
      $this->logAssetAction($assetId, 'assign', $details);

      flash('asset_msg', t('msg_asset_assigned'));
    } else {
      flash('asset_msg', t('msg_asset_assign_failed'), 'alert alert-danger');
    }

    redirect('index.php?page=assets/show&id=' . $assetId);
  }

  public function unassign()
  {
    requireCan('assets.assign', 'assets/index');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect('index.php?page=assets/index');
      return;
    }

    if (function_exists('verify_csrf') && isset($_POST['csrf_token'])) {
      verify_csrf('index.php?page=assets/index');
    }

    $assetId = (int)($_POST['asset_id'] ?? 0);
    if ($assetId <= 0) {
      redirect('index.php?page=assets/index');
      return;
    }

    $oldAsset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
    if (!$oldAsset) {
      flash('asset_msg', t('msg_asset_not_found'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($oldAsset, $childrenMap)) {
      flash('asset_msg', t('msg_asset_no_perm_unassign'), 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $prevUser = '';
    if (!empty($oldAsset->assigned_to)) {
      $prevUser = ' (كان بعهدة: ' . $this->getUserDisplayName((int)$oldAsset->assigned_to) . ')';
    }

    // تمرير جميع الحقول الحالية لمنع تصفيرها في Asset::update()
    $ok = $this->assetModel->update([
      'id'              => $assetId,
      'serial_no'       => $oldAsset->serial_no ?? '',
      'mac_address'     => $oldAsset->mac_address ?? '',
      'host_name'       => $oldAsset->host_name ?? '',
      'model'           => $oldAsset->model ?? '',
      'brand'           => $oldAsset->brand ?? '',
      'type'            => $oldAsset->type ?? '',
      'purchase_date'   => $oldAsset->purchase_date ?? null,
      'warranty_expiry' => $oldAsset->warranty_expiry ?? null,
      'status'          => $oldAsset->status ?? 'Active',
      'location_id'     => $oldAsset->location_id ?? null,
      'assigned_to'     => null,
      'notes'           => $oldAsset->notes ?? null,
      'spec_id'         => $oldAsset->spec_id ?? null,
      'cpu'             => $oldAsset->cpu ?? null,
      'gpu'             => $oldAsset->gpu ?? null,
      'ram'             => $oldAsset->ram ?? null,
      'storage'         => $oldAsset->storage ?? null,
      'psu'             => $oldAsset->psu ?? null,
      'os'              => $oldAsset->os ?? null,
      'network'         => $oldAsset->network ?? null,
    ]);

    if ($ok) {
      $details = "إخلاء عهدة وإلغاء تسليم الجهاز{$prevUser}";
      $this->logAssetAction($assetId, 'unassign', $details, $oldAsset);

      flash('asset_msg', t('msg_asset_unassigned'));
    } else {
      flash('asset_msg', t('msg_asset_unassign_failed'), 'alert alert-danger');
    }

    redirect('index.php?page=assets/show&id=' . $assetId);
  }

  public function exportXlsx()
  {
    requireCan('assets.view', 'dashboard/index');
    requireCan('reports.export', 'assets/index');

    $autoload = APPROOT . '/../vendor/autoload.php';
    echo "autoload path: " . $autoload . "<br>";
    echo "autoload exists? " . (file_exists($autoload) ? "YES" : "NO") . "<br>";
    exit;
  }


  /* ==========================
   * كتالوج المواصفات (Device Specs Catalog)
   * ========================== */


  /** مفاتيح باراميترات فلاتر الكتالوج في الرابط (للطباعة والقوالب المحفوظة) */
  private const CATALOG_PARAM_KEYS = [
    'cq', 'cram', 'cos', 'ccpu', 'cgpu', 'cstorage', 'ccampus', 'cusage', 'ctier', 'csort',
  ];

  /** تنظيف باراميترات فلاتر الكتالوج من أي مصدر (GET/POST/قالب محفوظ) */
  private function sanitizeCatalogParams(array $src): array
  {
    $params = [];
    foreach (self::CATALOG_PARAM_KEYS as $k) {
      $v = isset($src[$k]) && is_scalar($src[$k]) ? trim((string)$src[$k]) : '';
      if ($v !== '') $params[$k] = mb_substr($v, 0, 190);
    }
    if (isset($params['cusage']) && !in_array($params['cusage'], ['labs', 'assets', 'classrooms', 'unused'], true)) {
      unset($params['cusage']);
    }
    if (isset($params['ctier']) && !in_array($params['ctier'], ['modern', 'mid', 'old', 'unknown'], true)) {
      unset($params['ctier']);
    }
    if (isset($params['cstorage']) && !in_array($params['cstorage'], ['ssd', 'hdd', 'nvme'], true)) {
      unset($params['cstorage']);
    }
    if (isset($params['csort']) && !in_array($params['csort'], ['name', 'tier', 'usage', 'ram'], true)) {
      unset($params['csort']);
    }
    return $params;
  }

  /** فلاتر كتالوج المواصفات من الطلب */
  private function catalogFiltersFromRequest(): array
  {
    $src = $_GET;
    if (!isset($src['cq']) && isset($src['q'])) $src['cq'] = $src['q'];
    $p = $this->sanitizeCatalogParams(is_array($src) ? $src : []);
    return [
      'q'       => $p['cq'] ?? '',
      'brand'   => $p['cbrand'] ?? '',
      'ram'     => $p['cram'] ?? '',
      'os'      => $p['cos'] ?? '',
      'cpu'     => $p['ccpu'] ?? '',
      'gpu'     => $p['cgpu'] ?? '',
      'storage' => $p['cstorage'] ?? '',
      'campus'  => $p['ccampus'] ?? '',
      'usage'   => $p['cusage'] ?? '',
      'tier'    => $p['ctier'] ?? '',
      'sort'    => $p['csort'] ?? 'name',
    ];
  }

  /** نوع التخزين من نص المواصفة: nvme/ssd/hdd (NVMe لا تُحسب SSD عادية) */
  private function storageTypeMatches(string $storage, string $want): bool
  {
    $s = mb_strtolower($storage);
    return match ($want) {
      'nvme' => str_contains($s, 'nvme'),
      'ssd'  => (bool)array_filter(explode('+', $s),
                fn($part) => str_contains($part, 'ssd') && !str_contains($part, 'nvme')),
      'hdd'  => str_contains($s, 'hdd'),
      default => true,
    };
  }

  /** حجم الرام بالجيجا من نص مثل 16GB أو 2×8GB أو 512MB (للترتيب) */
  private function ramSizeGb(string $ram): float
  {
    $r = trim($ram);
    if (preg_match('/(\d+)\s*[x×]\s*(\d+(?:\.\d+)?)\s*(TB|GB|MB|G|M)?/iu', $r, $m)) {
      return (int)$m[1] * $this->capacityGb((float)$m[2], (string)($m[3] ?? 'GB'));
    }
    if (preg_match('/(\d+(?:\.\d+)?)\s*(TB|GB|MB|G|M)\b/iu', $r, $m)) {
      return $this->capacityGb((float)$m[1], (string)$m[2]);
    }
    return 0.0;
  }

  private function capacityGb(float $n, string $unit): float
  {
    return match (strtoupper($unit)) {
      'TB', 'T' => $n * 1024,
      'MB', 'M' => $n / 1024,
      default   => $n,
    };
  }

  /* ===== قوالب فلاتر الكتالوج المحفوظة لكل مستخدم ===== */

  private function catalogPresetSettingKey(): string
  {
    return 'catalog_filter_presets_' . (int)($_SESSION['user_id'] ?? 0);
  }

  /** @return array<int,array{name:string,params:array<string,string>}> */
  private function loadCatalogPresets(): array
  {
    if ((int)($_SESSION['user_id'] ?? 0) <= 0 || !class_exists('Setting')) {
      return [];
    }
    try {
      $raw = Setting::get($this->catalogPresetSettingKey(), '[]');
      $list = json_decode((string)$raw, true);
      if (!is_array($list)) return [];
      $out = [];
      foreach ($list as $item) {
        $name = trim((string)($item['name'] ?? ''));
        $params = $this->sanitizeCatalogParams(is_array($item['params'] ?? null) ? $item['params'] : []);
        if ($name !== '' && $params !== []) {
          $out[] = ['name' => mb_substr($name, 0, 60), 'params' => $params];
        }
      }
      return array_slice($out, 0, 20);
    } catch (Throwable $e) {
      return [];
    }
  }

  /** حفظ/حذف قالب فلتر كتالوج للمستخدم الحالي */
  public function specPreset()
  {
    requireCan('device_types.view', 'dashboard/index');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect('index.php?page=assets/index&view=catalog');
      return;
    }
    verify_csrf('index.php?page=assets/index&view=catalog');

    $params = $this->sanitizeCatalogParams($_POST);
    $back = 'index.php?page=assets/index&view=catalog'
      . (!empty($params) ? '&' . http_build_query($params) : '');
    $action = trim((string)($_POST['preset_action'] ?? ''));
    $name = mb_substr(trim((string)($_POST['preset_name'] ?? '')), 0, 60);
    if ((int)($_SESSION['user_id'] ?? 0) <= 0 || !class_exists('Setting')) {
      redirect($back);
      return;
    }

    $presets = $this->loadCatalogPresets();
    if ($action === 'delete') {
      $presets = array_values(array_filter($presets, fn($p) => $p['name'] !== $name));
      (new Setting())->setMany([
        $this->catalogPresetSettingKey() => json_encode($presets, JSON_UNESCAPED_UNICODE),
      ]);
      flash('asset_msg', t('specs_preset_deleted'), 'alert alert-success');
      redirect($back);
      return;
    }

    if ($name === '') {
      flash('asset_msg', t('specs_preset_name_required'), 'alert alert-danger');
      redirect($back);
      return;
    }
    if ($params === []) {
      flash('asset_msg', t('specs_preset_empty_filters'), 'alert alert-danger');
      redirect($back);
      return;
    }
    $existing = null;
    foreach ($presets as $i => $p) {
      if (mb_strtolower($p['name']) === mb_strtolower($name)) { $existing = $i; break; }
    }
    if ($existing === null && count($presets) >= 20) {
      flash('asset_msg', t('specs_preset_limit'), 'alert alert-danger');
      redirect($back);
      return;
    }
    if ($existing !== null) {
      $presets[$existing] = ['name' => $name, 'params' => $params];
    } else {
      $presets[] = ['name' => $name, 'params' => $params];
    }
    (new Setting())->setMany([
      $this->catalogPresetSettingKey() => json_encode($presets, JSON_UNESCAPED_UNICODE),
    ]);
    flash('asset_msg', t('specs_preset_saved'), 'alert alert-success');
    redirect($back);
  }

  private function specFilterOptions(array $specs): array
  {
    $opts = ['brand' => [], 'ram' => [], 'os' => [], 'campus' => []];
    foreach ($specs as $sp) {
      foreach (['brand', 'ram', 'os'] as $f) {
        $v = trim((string)($sp->$f ?? ''));
        if ($v !== '') $opts[$f][mb_strtolower($v)] = $v;
      }
      foreach (explode('||', (string)($sp->campuses ?? '')) as $campus) {
        $campus = trim($campus);
        if ($campus !== '') $opts['campus'][mb_strtolower($campus)] = $campus;
      }
    }
    foreach ($opts as $f => $vals) {
      $vals = array_values($vals);
      sort($vals, SORT_NATURAL | SORT_FLAG_CASE);
      $opts[$f] = $vals;
    }
    return $opts;
  }

  private function filterSpecs(array $specs, array $f): array
  {
    $filtered = array_values(array_filter($specs, function ($sp) use ($f) {
      if (($f['q'] ?? '') !== '') {
        $hay = mb_strtolower(implode(' ', [
          (string)($sp->name ?? ''), (string)($sp->brand ?? ''), (string)($sp->type ?? ''),
          (string)($sp->cpu ?? ''), (string)($sp->gpu ?? ''), (string)($sp->ram ?? ''),
          (string)($sp->storage ?? ''), (string)($sp->os ?? ''), (string)($sp->network ?? ''),
          (string)($sp->psu ?? ''), (string)($sp->notes ?? ''),
        ]));
        if (mb_strpos($hay, mb_strtolower($f['q'])) === false) return false;
      }
      foreach (['brand', 'ram', 'os'] as $field) {
        if (($f[$field] ?? '') !== ''
            && mb_strtolower(trim((string)($sp->$field ?? ''))) !== mb_strtolower($f[$field])) return false;
      }
      if (($f['cpu'] ?? '') !== ''
          && mb_strpos(mb_strtolower((string)($sp->cpu ?? '')), mb_strtolower($f['cpu'])) === false) return false;
      if (($f['gpu'] ?? '') !== ''
          && mb_strpos(mb_strtolower((string)($sp->gpu ?? '')), mb_strtolower($f['gpu'])) === false) return false;
      if (($f['storage'] ?? '') !== ''
          && !$this->storageTypeMatches((string)($sp->storage ?? ''), $f['storage'])) return false;
      if (($f['campus'] ?? '') !== '') {
        $campuses = array_map(
          fn($c) => mb_strtolower(trim($c)),
          explode('||', (string)($sp->campuses ?? ''))
        );
        if (!in_array(mb_strtolower($f['campus']), $campuses, true)) return false;
      }
      if (($f['tier'] ?? '') !== '') {
        $model = $this->deviceSpecModel();
        $tier = ($model && method_exists($model, 'tierFor'))
          ? $model->tierFor($sp)['tier'] : 'unknown';
        if ($tier !== $f['tier']) return false;
      }
      $usage = $f['usage'] ?? '';
      if ($usage === 'labs' && (int)($sp->devices_count ?? 0) <= 0) return false;
      if ($usage === 'assets' && (int)($sp->assets_count ?? 0) <= 0) return false;
      if ($usage === 'classrooms' && (int)($sp->classroom_devices ?? 0) <= 0) return false;
      if ($usage === 'unused' && ((int)($sp->devices_count ?? 0) > 0
          || (int)($sp->assets_count ?? 0) > 0
          || (int)($sp->classroom_devices ?? 0) > 0)) return false;
      return true;
    }));
    return $this->sortSpecs($filtered, (string)($f['sort'] ?? 'name'));
  }

  /** ترتيب بطاقات الكتالوج: الاسم / درجة القوة / الاستخدام / حجم الرام */
  private function sortSpecs(array $specs, string $sort): array
  {
    if ($sort === 'name' || count($specs) < 2) {
      usort($specs, fn($a, $b) => strnatcasecmp((string)($a->name ?? ''), (string)($b->name ?? ''))
        ?: (int)($a->id ?? 0) <=> (int)($b->id ?? 0));
      return $specs;
    }
    $model = $this->deviceSpecModel();
    $key = function ($sp) use ($sort, $model) {
      return match ($sort) {
        // غير المصنفة أخيراً
        'tier'  => ($model && method_exists($model, 'tierFor'))
          ? ($model->tierFor($sp)['score'] ?? -1) : -1,
        // نفس مجموع «أين يستخدم؟» المعروض: معامل + أصول + قاعات
        'usage' => (int)($sp->devices_count ?? 0) + (int)($sp->assets_count ?? 0)
          + (int)($sp->classroom_devices ?? 0),
        'ram'   => $this->ramSizeGb((string)($sp->ram ?? '')),
        default => 0,
      };
    };
    usort($specs, function ($a, $b) use ($key) {
      $cmp = $key($b) <=> $key($a);
      return $cmp !== 0 ? $cmp
        : (strnatcasecmp((string)($a->name ?? ''), (string)($b->name ?? ''))
          ?: (int)($a->id ?? 0) <=> (int)($b->id ?? 0));
    });
    return $specs;
  }

  /** طباعة كتالوج المواصفات بفلاتره الحالية — صفحة رسمية مستقلة */
  public function specPrint()
  {
    requireCan('device_types.view', 'dashboard/index');
    $this->syncSpecCatalog();
    $filters = $this->catalogFiltersFromRequest();
    $specs = $this->filterSpecs($this->loadSpecs(''), $filters);
    $this->view('assets/spec_print', [
      'specs'   => $specs,
      'filters' => $filters,
    ]);
  }

  /**
   * تصدير أنواع الأجهزة بفلاترها الحالية إلى Excel بنفس تنسيق
   * ملف حصر الأجهزة الأصلي: ورقة ملخص أولى (إجماليات كل مقر
   * وتوزيع التصنيف)، ثم ورقة RTL لكل مقر فيها مجموعات المعامل
   * المستخدمة للأنواع المفلترة بأعمدة الحصر وترتيبها، وورقة
   * «بدون مقر» للأنواع غير المستخدمة بأي معمل (عمود المعمل فارغ).
   * xlsx عبر PhpSpreadsheet إن وُجدت vendor، وإلا الكاتب الأصلي،
   * وإن غابت إضافة zip أيضاً يسقط إلى CSV بأعمدة الحصر + المقر.
   */
  public function specExport()
  {
    requireCan('device_types.view', 'dashboard/index');
    requireCan('reports.export', 'assets/index&view=catalog');
    $this->syncSpecCatalog();
    $filters = $this->catalogFiltersFromRequest();
    $specs = $this->filterSpecs($this->loadSpecs(''), $filters);
    $model = $this->deviceSpecModel();

    $sheets = $this->catalogExportSheets($specs, $model, $filters);
    $stamp = date('Y-m-d_His');

    $xlsx = null;
    if ($this->censusExportLib()) {
      $xlsx = CensusExcelExport::buildXlsx($sheets);
    }

    $format = $xlsx !== null ? 'xlsx' : 'csv';
    if (class_exists('ActionLog')) {
      try {
        ActionLog::record([
          'module'      => 'assets',
          'action_type' => 'export',
          'item_id'     => 0,
          'item_name'   => t('specs_print_title'),
          'note'        => t('specs_export_log', [
            'count'  => count($specs),
            'format' => strtoupper($format),
          ]),
        ]);
      } catch (Throwable $e) {
      }
    }

    while (ob_get_level() > 0) {
      ob_end_clean();
    }
    if ($xlsx !== null) {
      header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
      header('Content-Disposition: attachment; filename="specs_catalog_' . $stamp . '.xlsx"');
      header('Content-Length: ' . strlen($xlsx));
      header('Pragma: no-cache');
      header('Expires: 0');
      echo $xlsx;
      exit;
    }

    // CSV لا يدعم الأوراق: أعمدة الحصر نفسها + عمود المقر أخيراً
    $rows = $this->catalogExportCsvRows($sheets);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="specs_catalog_' . $stamp . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $row) {
      // حماية من حقن الصيغ عند فتح CSV في Excel
      $safe = array_map(function ($v) {
        if (is_string($v) && $v !== '' && str_contains("=+-@\t\r", $v[0])) {
          return "'" . $v;
        }
        return $v;
      }, $row);
      fputcsv($out, $safe, ';', '"', '');
    }
    fclose($out);
    exit;
  }

  private function censusExportLib(): bool
  {
    if (!class_exists('CensusExcelExport') && defined('APPROOT')
        && is_file(APPROOT . '/libraries/CensusExcelExport.php')) {
      require_once APPROOT . '/libraries/CensusExcelExport.php';
    }
    return class_exists('CensusExcelExport');
  }

  /** مجموعات المعامل مع معاملها ومقرها (لتصدير الحصر) */
  private function labGroupsForExport(): array
  {
    try {
      if (!class_exists('Lab') && defined('APPROOT')
          && is_file(APPROOT . '/models/Lab.php')) {
        require_once APPROOT . '/models/Lab.php';
      }
      if (!class_exists('Lab')) {
        return [];
      }
      $labModel = new Lab();
      return method_exists($labModel, 'getAllGroupsWithLab')
        ? ($labModel->getAllGroupsWithLab() ?: [])
        : [];
    } catch (Throwable $e) {
      error_log('[AssetsController::labGroupsForExport] ' . $e->getMessage());
      return [];
    }
  }

  /**
   * أوراق التصدير: ملخص + ورقة حصر لكل مقر + «بدون مقر».
   * كل صف بمجموعة معامل تستخدم نوعاً من الأنواع المفلترة،
   * وفلتر المقر الحالي يقصر الصفوف على ذلك المقر.
   *
   * @return array<int,array{name:string,rows:array,widths:array,filter?:bool}>
   */
  private function catalogExportSheets(array $specs, $model, array $filters): array
  {
    $byId = [];
    $byName = [];
    foreach ($specs as $sp) {
      $byId[(int)($sp->id ?? 0)] = $sp;
      $nameKey = mb_strtolower(trim((string)($sp->name ?? '')));
      if ($nameKey !== '' && !isset($byName[$nameKey])) {
        $byName[$nameKey] = $sp;
      }
    }
    $tierOf = function ($sp) use ($model): string {
      return ($model && method_exists($model, 'tierFor'))
        ? (string)($model->tierFor($sp)['tier'] ?? 'unknown')
        : 'unknown';
    };

    // عناصر الحصر: مجموعات المعامل المرتبطة بالأنواع المفلترة
    $items = [];
    $usedSpecIds = [];
    foreach ($this->labGroupsForExport() as $g) {
      if (empty($g->id)) continue; // معمل بلا مجموعات
      $campus = trim((string)($g->campus ?? ''));
      if (($filters['campus'] ?? '') !== ''
          && mb_strtolower($campus) !== mb_strtolower($filters['campus'])) continue;
      $spec = $byId[(int)($g->spec_id ?? 0)] ?? null;
      if ($spec === null && empty($g->spec_id)) {
        // ربط احتياطي بالاسم لمجموعة لم تُربط بعد بنوعها
        $spec = $byName[mb_strtolower(trim((string)($g->device_type ?? '')))] ?? null;
      }
      if ($spec === null) continue;
      $usedSpecIds[(int)$spec->id] = true;
      $items[] = [
        'campus'  => $campus,
        'lab'     => (string)($g->lab_name ?? ''),
        'group'   => $g,
        'spec'    => $spec,
        'spec_id' => (int)$spec->id,
      ];
    }

    // أنواع غير مستخدمة بأي معمل ضمن الفلاتر: صفوف «بدون مقر»
    // بعمود معمل فارغ، وعدد الأجهزة = أصول العهدة المرتبطة إن وجدت
    $unusedRows = [];
    $unusedSpecs = [];
    if ($this->censusExportLib()) {
      foreach ($specs as $sp) {
        if (isset($usedSpecIds[(int)($sp->id ?? 0)])) continue;
        $unusedSpecs[] = $sp;
        $unusedRows[] = CensusExcelExport::row(0, '', [
          'device_type'   => (string)($sp->name ?? ''),
          // لا نخلط عدد العهدة بعدد أجهزة الحصر حتى لا تختل الإجماليات/إعادة الاستيراد
          'device_count'  => '',
          'monitor_type'  => '',
          'monitor_count' => '',
        ], $sp);
      }
    }

    // ورقة الملخص: صف لكل مقر + «بدون مقر» + إجمالي
    $summaryRows = [[
      t('specs_filter_campus_label'), t('specs_total_cards'),
      t('specs_total_groups'), t('specs_total_devices'),
      t('specs_tier_modern'), t('specs_tier_mid'),
      t('specs_tier_old'), t('specs_tier_unknown'),
    ]];
    $perCampus = [];
    foreach ($items as $item) {
      $key = $item['campus'] !== '' ? $item['campus'] : t('specs_export_no_campus');
      if (!isset($perCampus[$key])) {
        $perCampus[$key] = ['spec_ids' => [], 'groups' => 0, 'devices' => 0];
      }
      $perCampus[$key]['spec_ids'][$item['spec_id']] = true;
      $perCampus[$key]['groups']++;
      $perCampus[$key]['devices'] += (int)($item['group']->device_count ?? 0);
    }
    if ($unusedSpecs !== []) {
      $key = t('specs_export_no_campus');
      if (!isset($perCampus[$key])) {
        $perCampus[$key] = ['spec_ids' => [], 'groups' => 0, 'devices' => 0];
      }
      foreach ($unusedSpecs as $sp) {
        $perCampus[$key]['spec_ids'][(int)($sp->id ?? 0)] = true;
      }
    }
    // «بدون مقر» أخيراً بصفوف الملخص كما بالأوراق
    $noCampusKey = t('specs_export_no_campus');
    if (isset($perCampus[$noCampusKey])) {
      $noCampusSum = $perCampus[$noCampusKey];
      unset($perCampus[$noCampusKey]);
      $perCampus[$noCampusKey] = $noCampusSum;
    }
    $totals = ['groups' => 0, 'devices' => 0];
    foreach ($perCampus as $campus => $sum) {
      $tiers = ['modern' => 0, 'mid' => 0, 'old' => 0, 'unknown' => 0];
      foreach (array_keys($sum['spec_ids']) as $specId) {
        if (!isset($byId[$specId])) continue;
        $tier = $tierOf($byId[$specId]);
        $tiers[isset($tiers[$tier]) ? $tier : 'unknown']++;
      }
      $summaryRows[] = [
        $campus, count($sum['spec_ids']), $sum['groups'], $sum['devices'],
        $tiers['modern'], $tiers['mid'], $tiers['old'], $tiers['unknown'],
      ];
      $totals['groups'] += $sum['groups'];
      $totals['devices'] += $sum['devices'];
    }
    // الإجمالي: الأنواع والتصنيف بعدّ مميز (النوع قد يظهر بأكثر من مقر)
    $totalTiers = ['modern' => 0, 'mid' => 0, 'old' => 0, 'unknown' => 0];
    foreach ($specs as $sp) {
      $tier = $tierOf($sp);
      $totalTiers[isset($totalTiers[$tier]) ? $tier : 'unknown']++;
    }
    $summaryRows[] = [
      t('specs_export_total'), count($specs), $totals['groups'], $totals['devices'],
      $totalTiers['modern'], $totalTiers['mid'],
      $totalTiers['old'], $totalTiers['unknown'],
    ];

    $sheets = [[
      'name'   => t('specs_export_summary'),
      'rows'   => $summaryRows,
      'widths' => [34, 16, 16, 16, 12, 12, 12, 14],
      'filter' => false,
    ]];
    if ($this->censusExportLib()) {
      foreach (CensusExcelExport::sheets($items, $unusedRows, t('specs_export_no_campus')) as $sh) {
        $sheets[] = $sh;
      }
    }
    return $sheets;
  }

  /** صفوف CSV الاحتياطي: أوراق الحصر مدمجة بعمود مقر أخير (بدون الملخص) */
  private function catalogExportCsvRows(array $sheets): array
  {
    $headers = $this->censusExportLib()
      ? CensusExcelExport::headers()
      : ['ح', 'معمل', 'نوع الجهاز', 'المعالج', 'كرت الشاشة', 'الرام', 'الذاكرة',
         'مزود الطاقة', 'النظام', 'الانترنت', 'العدد الاجهزة', 'نوع الشاشة',
         'العدد الشاشات', 'التطوير', 'الويندوز', 'البرامج والتحديثات'];
    $rows = [array_merge($headers, [t('specs_export_campuses')])];
    foreach (array_slice($sheets, 1) as $sheet) {
      foreach (array_slice((array)($sheet['rows'] ?? []), 1) as $row) {
        $row = array_values((array)$row);
        $row[] = (string)($sheet['name'] ?? '');
        $rows[] = $row;
      }
    }
    return $rows;
  }

  public function specSave()
  {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    requireCan($id > 0 ? 'device_types.edit' : 'device_types.create', 'assets/index&view=catalog');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect('index.php?page=assets/index&view=catalog');
      return;
    }
    verify_csrf('index.php?page=assets/index&view=catalog');

    $fields = ['name', 'brand', 'type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network', 'notes'];
    $specData = [];
    foreach ($fields as $f) {
      $specData[$f] = trim((string)($_POST[$f] ?? ''));
    }

    if ($specData['name'] === '') {
      flash('asset_msg', t('specs_name_required'), 'alert alert-danger');
      redirect('index.php?page=assets/index&view=catalog');
      return;
    }

    $specModel = $this->deviceSpecModel();
    if (!$specModel) {
      flash('asset_msg', t('specs_unavailable'), 'alert alert-danger');
      redirect('index.php?page=assets/index&view=catalog');
      return;
    }

    try {
      if ($id > 0) {
        $ok = $this->specUpdate($specModel, $id, $specData);
        if ($ok) {
          $this->logSpecAction('update', $id, $specData['name']);
          flash('asset_msg', t('specs_updated'));
        } else {
          flash('asset_msg', t('specs_save_failed'), 'alert alert-danger');
        }
      } else {
        $newId = (int)$specModel->create($specData);
        if ($newId > 0) {
          $this->logSpecAction('create', $newId, $specData['name']);
          flash('asset_msg', t('specs_created'));
        } else {
          flash('asset_msg', t('specs_save_failed'), 'alert alert-danger');
        }
      }
    } catch (Throwable $e) {
      flash('asset_msg', t('specs_save_failed'), 'alert alert-danger');
    }

    redirect('index.php?page=assets/index&view=catalog');
  }

  public function specDelete()
  {
    requireCan('device_types.delete', 'assets/index&view=catalog');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect('index.php?page=assets/index&view=catalog');
      return;
    }
    verify_csrf('index.php?page=assets/index&view=catalog');

    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $specModel = $this->deviceSpecModel();
    if ($id <= 0 || !$specModel) {
      flash('asset_msg', t('specs_not_found'), 'alert alert-danger');
      redirect('index.php?page=assets/index&view=catalog');
      return;
    }

    try {
      $existing = method_exists($specModel, 'getById') ? $specModel->getById($id) : null;
      $name = is_object($existing) ? (string)($existing->name ?? '') : (string)($existing['name'] ?? '');
      $usage = method_exists($specModel, 'usageCounts') ? $specModel->usageCounts($id) : [];
      if ((int)($usage['groups'] ?? 0) > 0) {
        // النوع مشتق من مجموعات المعامل: حذفه يعيده الـbackfill فوراً
        flash('asset_msg', t('specs_delete_in_labs'), 'alert alert-warning');
      } elseif ((int)($usage['classroom_devices'] ?? 0) > 0 || (int)($usage['classrooms'] ?? 0) > 0) {
        // نوع مستخدم بعناصر قاعات: الحذف يضيّع الربط، فيُمنع مثل المعامل
        flash('asset_msg', t('specs_delete_in_classrooms'), 'alert alert-warning');
      } elseif ($specModel->delete($id)) {
        $this->logSpecAction('delete', $id, $name !== '' ? $name : ('#' . $id));
        flash('asset_msg', t('specs_deleted'));
      } else {
        flash('asset_msg', t('specs_delete_failed'), 'alert alert-danger');
      }
    } catch (Throwable $e) {
      flash('asset_msg', t('specs_delete_failed'), 'alert alert-danger');
    }

    redirect('index.php?page=assets/index&view=catalog');
  }

  /** دمج بطاقات كتالوج متشابهة (أو مختارة يدوياً) في بطاقة باقية */
  public function specMerge()
  {
    requireCan('device_types.edit', 'assets/index&view=catalog');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect('index.php?page=assets/index&view=catalog');
      return;
    }
    verify_csrf('index.php?page=assets/index&view=catalog');

    $keeperId = isset($_POST['keeper_id']) ? (int)$_POST['keeper_id'] : 0;
    $ids = [];
    foreach ((array)($_POST['merge_ids'] ?? []) as $v) {
      $ids[] = (int)$v;
    }
    $ids = array_values(array_unique(array_filter($ids, fn($id) => $id > 0)));
    if ($keeperId <= 0 && count($ids) >= 2) {
      $keeperId = $ids[0];
    }
    $mergeIds = array_values(array_filter($ids, fn($id) => $id !== $keeperId));

    $specModel = $this->deviceSpecModel();
    if (!$specModel || !method_exists($specModel, 'mergeCards') || $keeperId <= 0 || $mergeIds === []) {
      flash('asset_msg', t('specs_merge_invalid'), 'alert alert-danger');
      redirect('index.php?page=assets/index&view=catalog');
      return;
    }

    try {
      $res = $specModel->mergeCards($keeperId, $mergeIds);
    } catch (Throwable $e) {
      $res = ['ok' => false];
    }
    if (!empty($res['ok'])) {
      if (class_exists('ActionLog')) {
        try {
          ActionLog::record([
            'module'      => 'assets',
            'action_type' => 'update',
            'item_id'     => $keeperId,
            'item_name'   => (string)($res['keeper_name'] ?? ''),
            'note'        => t('specs_merge_log', [
              'merged' => implode('، ', (array)($res['merged_names'] ?? [])),
              'keeper' => (string)($res['keeper_name'] ?? ''),
              'assets' => (int)($res['assets_moved'] ?? 0),
              'groups' => (int)($res['groups_moved'] ?? 0),
              'classrooms' => (int)($res['classroom_items_moved'] ?? 0),
            ]),
            'before_data' => ['merged_ids' => $mergeIds, 'merged_names' => (array)($res['merged_names'] ?? [])],
            'after_data'  => ['keeper_id' => $keeperId, 'keeper_name' => (string)($res['keeper_name'] ?? ''),
                              'assets_moved' => (int)($res['assets_moved'] ?? 0),
                              'groups_moved' => (int)($res['groups_moved'] ?? 0),
                              'classroom_items_moved' => (int)($res['classroom_items_moved'] ?? 0)],
          ]);
        } catch (Throwable $e) {
        }
      }
      flash('asset_msg', t('specs_merge_done', [
        'count'  => (int)($res['merged'] ?? 0),
        'keeper' => (string)($res['keeper_name'] ?? ''),
        'assets' => (int)($res['assets_moved'] ?? 0),
        'groups' => (int)($res['groups_moved'] ?? 0),
        'classrooms' => (int)($res['classroom_items_moved'] ?? 0),
      ]));
    } else {
      flash('asset_msg', t('specs_merge_failed'), 'alert alert-danger');
    }
    redirect('index.php?page=assets/index&view=catalog');
  }

  /**
   * مزامنة كتالوج أنواع الأجهزة قبل العرض/الطباعة/التصدير:
   * إنشاء البطاقات من مجموعات المعامل أولاً، ثم توحيد الصيغ ودمج
   * المتطابقة، ثم backfill أخير لأي مجموعة بقيت بلا بطاقة (منها
   * الروابط المعلّقة لبطاقات محذوفة بعد تصفير يدوي).
   */
  private function syncSpecCatalog(): void
  {
    // المزامنة تكتب وتدمج وتحذف: لا تُحرَّك بصلاحية العرض فقط (GET)
    if (function_exists('can') && !can('device_types.edit')) {
      return;
    }
    try {
      $specModel = $this->deviceSpecModel();
      if (!$specModel) {
        return;
      }
      if (method_exists($specModel, 'backfillFromLabGroups')) {
        $specModel->backfillFromLabGroups();
      }
      if (method_exists($specModel, 'normalizeExistingFormats')) {
        $specModel->normalizeExistingFormats();
      }
      if (method_exists($specModel, 'backfillFromLabGroups')) {
        $specModel->backfillFromLabGroups();
      }
    } catch (Throwable $e) {
      error_log('[AssetsController::syncSpecCatalog] ' . $e->getMessage());
    }
  }

  /** نموذج الكتالوج إن وُجد، وإلا null — لا يكسر أي صفحة */
  private function deviceSpecModel()
  {
    if ($this->specModelTried) {
      return $this->specModel;
    }
    $this->specModelTried = true;
    try {
      if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
        require_once APPROOT . '/models/DeviceSpec.php';
      }
      if (class_exists('DeviceSpec')) {
        $this->specModel = new DeviceSpec();
      }
    } catch (Throwable $e) {
      $this->specModel = null;
    }
    return $this->specModel;
  }

  /** بطاقات الكتالوج ككائنات موحّدة (حتى لو رجع الموديل مصفوفات) */
  private function loadSpecs(string $q): array
  {
    try {
      $specModel = $this->deviceSpecModel();
      if (!$specModel || !method_exists($specModel, 'getAll')) {
        return [];
      }
      $rows = $specModel->getAll($q);
      if (!is_array($rows)) {
        return [];
      }
      return array_values(array_map(fn($r) => is_object($r) ? $r : (object)(array)$r, $rows));
    } catch (Throwable $e) {
      return [];
    }
  }

  /** update بتوقيع (id, data) أو (data) حسب الموديل */
  private function specUpdate($specModel, int $id, array $specData): bool
  {
    $ref = new ReflectionMethod($specModel, 'update');
    if ($ref->getNumberOfParameters() >= 2) {
      return (bool)$specModel->update($id, $specData);
    }
    $specData['id'] = $id;
    return (bool)$specModel->update($specData);
  }

  private function logSpecAction(string $action, int $specId, string $name): void
  {
    if (!class_exists('ActionLog')) {
      return;
    }
    try {
      ActionLog::record([
        'module'      => 'assets',
        'action_type' => $action,
        'item_id'     => $specId,
        'item_name'   => $name,
        'note'        => t('specs_catalog_title') . ': ' . $name,
      ]);
    } catch (Throwable $e) {
    }
  }

  /**
   * يملأ $data بـ spec_id + مواصفات الجهاز الخاصة (cpu..network):
   * - بطاقة مختارة من الكتالوج => تُستخدم كما هي.
   * - إدخال يدوي (موديل + أي مواصفة) => findOrCreate لبطاقة وربطها.
   * أي خطأ في الكتالوج لا يمنع حفظ الجهاز.
   */
  private function resolveSpecForAsset(array &$data, array $rawPost): void
  {
    $overrideFields = ['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'];
    $overrides = [];
    foreach ($overrideFields as $f) {
      $v = trim((string)($rawPost[$f] ?? ''));
      if ($v !== '' && class_exists('DeviceSpec')) {
        $v = DeviceSpec::normalizeField($f, $v);
      }
      $overrides[$f] = $v;
      $data[$f] = $v !== '' ? $v : null;
    }

    $specId = isset($rawPost['spec_id']) ? (int)$rawPost['spec_id'] : 0;
    $specModel = $this->deviceSpecModel();

    try {
      if ($specId > 0 && $specModel && method_exists($specModel, 'getById')) {
        if (!$specModel->getById($specId)) {
          $specId = 0;
        }
      }

      if ($specId <= 0 && $specModel && method_exists($specModel, 'findOrCreate')) {
        $modelName = trim((string)($data['model'] ?? ''));
        $hasSpec = false;
        foreach ($overrides as $v) {
          if ($v !== '') { $hasSpec = true; break; }
        }
        if ($modelName !== '' && $hasSpec) {
          $brand = trim((string)($data['brand'] ?? ''));
          $specId = (int)$specModel->findOrCreate([
            'name'    => trim($brand . ' ' . $modelName) !== '' ? trim($brand . ' ' . $modelName) : $modelName,
            'brand'   => $brand,
            'type'    => trim((string)($data['type'] ?? '')),
            'cpu'     => $overrides['cpu'],
            'gpu'     => $overrides['gpu'],
            'ram'     => $overrides['ram'],
            'storage' => $overrides['storage'],
            'psu'     => $overrides['psu'],
            'os'      => $overrides['os'],
            'network' => $overrides['network'],
            'notes'   => '',
          ]);
        }
      }
    } catch (Throwable $e) {
      $specId = $specId > 0 ? $specId : 0;
    }

    $data['spec_id'] = $specId > 0 ? $specId : null;
  }

  /* ==========================
   * Helpers (صلاحيات + مواقع)
   * ========================== */

  private function userCanAssignCustody(): bool
  {
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
      return true;
    }
    return function_exists('can') && can('assets.assign');
  }

  private function canAddAssetsAnywhere(): bool
  {
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
      return true;
    }
    if (function_exists('getAllowedLocationIds')) {
      return getAllowedLocationIds() === null;
    }
    return false;
  }

  /**
   * يرجع:
   * - null => جميع المواقع (scope_mode = all)
   * - []   => نطاق شخصي (scope_mode = own)
   * - [..] => مواقع محددة (scope_mode = locations)
   */
  private function getAllowedLocationIdsForAssets()
  {
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
      return null;
    }

    if (function_exists('getAllowedLocationIds')) {
      $allowed = getAllowedLocationIds();
      if ($allowed === null) {
        return null;
      }
      if (is_array($allowed)) {
        return array_values(array_unique(array_filter(array_map('intval', $allowed), fn($v) => $v > 0)));
      }
    }

    return [];
  }

  /**
   * التحقق من أحقية الوصول لصف جهاز معيّن وفق نطاق الدور (all / locations / own)
   */
  private function canAccessAsset($asset, array $childrenMap = []): bool
  {
    if (!$asset) {
      return false;
    }

    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
      return true;
    }

    if (function_exists('canAccessAssetRow')) {
      return (bool)canAccessAssetRow($asset);
    }

    $allowed = $this->getAllowedLocationIdsForAssets();
    if ($allowed === null) {
      return true;
    }

    $uid        = (int)($_SESSION['user_id'] ?? 0);
    $assignedTo = (int)($asset->assigned_to ?? 0);

    // الجهاز في عهدة المستخدم نفسه
    if ($uid > 0 && $assignedTo === $uid) {
      return true;
    }

    if (empty($allowed)) {
      return false;
    }

    $expanded = !empty($childrenMap)
      ? $this->expandIdsWithDescendants($allowed, $childrenMap)
      : $allowed;

    $locId = (int)($asset->location_id ?? 0);
    return $locId > 0 && in_array($locId, $expanded, true);
  }

  private function getAddableLocationIdsForUser()
  {
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
      return null;
    }

    if (function_exists('getAllowedLocationIds')) {
      $allowedLocs = getAllowedLocationIds();
      if ($allowedLocs === null) {
        return null;
      }
      if (is_array($allowedLocs)) {
        return array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));
      }
    }

    return [];
  }

  private function userHasAnyAddableLocation($childrenMap): bool
  {
    $ids = $this->getAddableLocationIdsForUser();
    if ($ids === null) {
      return true;
    }
    if (!is_array($ids) || count($ids) === 0) {
      return false;
    }
    $ids = $this->expandIdsWithDescendants($ids, $childrenMap);
    return count($ids) > 0;
  }

  private function canAddAssetToLocation($locationId, array $childrenMap = [], array $parentMap = []): bool
  {
    $locationId = (int)$locationId;
    if ($locationId <= 0) {
      return false;
    }

    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
      return true;
    }

    if (function_exists('getAllowedLocationIds')) {
      $allowedLocs = getAllowedLocationIds();
      if ($allowedLocs === null) {
        return true;
      }
      if (is_array($allowedLocs) && !empty($allowedLocs)) {
        $expanded = !empty($childrenMap)
          ? $this->expandIdsWithDescendants($allowedLocs, $childrenMap)
          : array_map('intval', $allowedLocs);
        return in_array($locationId, $expanded, true);
      }
    }

    if (function_exists('canManageLocation')) {
      if (canManageLocation($locationId, 'add') || canManageLocation($locationId, 'manage')) {
        return true;
      }
      foreach ($this->getAncestors($locationId, $parentMap) as $anc) {
        if (canManageLocation($anc, 'add') || canManageLocation($anc, 'manage')) {
          return true;
        }
      }
    }

    return false;
  }

  private function buildLocationMaps($locations)
  {
    $childrenMap = [];
    $parentMap   = [];
    foreach ($locations as $l) {
      $id  = (int)$l->id;
      $pid = !empty($l->parent_id) ? (int)$l->parent_id : 0;
      $parentMap[$id] = $pid;
      if (!isset($childrenMap[$pid])) {
        $childrenMap[$pid] = [];
      }
      $childrenMap[$pid][] = $id;
    }
    return [$childrenMap, $parentMap];
  }

  private function getDescendants($rootId, $childrenMap)
  {
    $rootId = (int)$rootId;
    $out    = [];
    $queue  = [$rootId];
    while (!empty($queue)) {
      $cur = array_shift($queue);
      if (!isset($childrenMap[$cur])) {
        continue;
      }
      foreach ($childrenMap[$cur] as $child) {
        $out[]   = (int)$child;
        $queue[] = (int)$child;
      }
    }
    return array_values(array_unique($out));
  }

  private function expandIdsWithDescendants($ids, $childrenMap)
  {
    $set = [];
    foreach ($ids as $id) {
      $id = (int)$id;
      if ($id <= 0) {
        continue;
      }
      $set[$id] = true;
      foreach ($this->getDescendants($id, $childrenMap) as $d) {
        $set[(int)$d] = true;
      }
    }
    return array_map('intval', array_keys($set));
  }

  private function getAncestors($id, $parentMap)
  {
    $id   = (int)$id;
    $out  = [];
    $seen = [];
    while (isset($parentMap[$id]) && (int)$parentMap[$id] > 0) {
      $id = (int)$parentMap[$id];
      if (isset($seen[$id])) {
        break;
      }
      $seen[$id] = true;
      $out[]     = $id;
    }
    return $out;
  }

  private function generateUniqueAssetTag(): string
  {
    for ($i = 0; $i < 10; $i++) {
      $rand = strtoupper(bin2hex(random_bytes(2)));
      $tag  = 'AST-' . date('Ymd-His') . '-' . $rand;

      if (method_exists($this->assetModel, 'assetTagExists')) {
        if (!$this->assetModel->assetTagExists($tag)) {
          return $tag;
        }
      } else {
        return $tag;
      }
    }
    return 'AST-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(3)));
  }

  private function logAssetAction(int $assetId, string $action, ?string $details = null, $assetSnapshot = null): void
  {
    $userId = (int)($_SESSION['user_id'] ?? 0);

    if ($this->assetLogModel && method_exists($this->assetLogModel, 'add')) {
      try {
        $this->assetLogModel->add($assetId, $userId > 0 ? $userId : null, $action, $details);
      } catch (Throwable $e) {
      }
    }

    if (!class_exists('ActionLog')) {
      return;
    }

    try {
      $assetObj = $assetSnapshot;
      if (!$assetObj && $assetId > 0 && method_exists($this->assetModel, 'getAssetById')) {
        $assetObj = $this->assetModel->getAssetById($assetId);
      }

      $brand = trim((string)($assetObj->brand ?? ''));
      $model = trim((string)($assetObj->model ?? ''));
      $type  = trim((string)($assetObj->type ?? ''));
      $tag   = trim((string)($assetObj->asset_tag ?? ''));

      $titleParts = array_filter([$brand, $model]);
      $baseTitle  = !empty($titleParts) ? implode(' ', $titleParts) : ($type !== '' ? $type : "جهاز #{$assetId}");
      $itemName   = $tag !== '' ? "{$baseTitle} [{$tag}]" : $baseTitle;

      $locId   = !empty($assetObj->location_id) ? (int)$assetObj->location_id : null;
      $locName = trim((string)($assetObj->location_name ?? ''));
      if ($locId && $locName === '' && method_exists($this->locationModel, 'getLocationById')) {
        $locRow = $this->locationModel->getLocationById($locId);
        if ($locRow) {
          $locName = (string)($locRow->name_ar ?? $locRow->name ?? "#{$locId}");
        }
      }

      $mappedAction = match ($action) {
        'create'                         => 'create',
        'transfer', 'assign', 'unassign' => 'transfer',
        'delete'                         => 'delete',
        default                          => 'update',
      };

      ActionLog::record([
        'module'        => 'assets',
        'action_type'   => $mappedAction,
        'item_id'       => $assetId,
        'item_name'     => $itemName,
        'location_id'   => $locId,
        'location_name' => $locName !== '' ? $locName : null,
        'note'          => $details,
      ]);
    } catch (Throwable $e) {
    }
  }

  private function buildAssetUpdateDetails($oldAsset, array $newData, array $locationsAll): string
  {
    $locMap = [];
    foreach ($locationsAll as $l) {
      $locMap[(int)($l->id ?? 0)] = $l->name_ar ?? ($l->name ?? ('موقع#' . (int)($l->id ?? 0)));
    }

    $pairs = [
      'asset_tag'       => 'Tag',
      'type'            => 'النوع',
      'brand'           => 'الماركة',
      'model'           => 'الموديل',
      'serial_no'       => 'Serial',
      'mac_address'     => 'MAC',
      'host_name'       => 'Host Name',
      'status'          => 'الحالة',
      'purchase_date'   => 'تاريخ الشراء',
      'warranty_expiry' => 'انتهاء الضمان',
      'notes'           => 'ملاحظات',
      'location_id'     => 'الموقع',
      'assigned_to'     => 'المستلم',
    ];

    $changes = [];
    foreach ($pairs as $k => $label) {
      $oldVal = $oldAsset->$k ?? null;
      $newVal = $newData[$k] ?? null;

      $oldVal = is_string($oldVal) ? trim($oldVal) : $oldVal;
      $newVal = is_string($newVal) ? trim($newVal) : $newVal;

      if ($k === 'location_id') {
        $oldVal = $locMap[(int)$oldVal] ?? (string)(int)$oldVal;
        $newVal = $locMap[(int)$newVal] ?? (string)(int)$newVal;
      }

      if ((string)$oldVal !== (string)$newVal) {
        $changes[] = "{$label}: {$oldVal} → {$newVal}";
      }
    }

    if (empty($changes)) {
      return "تم حفظ التعديل بدون تغييرات واضحة";
    }
    return implode(" | ", $changes);
  }

  public function exportCsv()
  {
    requireCan('assets.view', 'dashboard/index');
    requireCan('reports.export', 'assets/index');

    $locationId      = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;
    $includeChildren = !empty($_GET['include_children']) ? 1 : 0;

    $filters = [
      'location_id'      => $locationId,
      'q'                => trim((string)($_GET['q'] ?? '')),
      'include_children' => $includeChildren,
    ];

    $w = $_GET['w'] ?? ($_GET['warranty'] ?? '');

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    $allowedLocationIds = $this->getAllowedLocationIdsForAssets();
    if (is_array($allowedLocationIds)) {
      $allowedLocationIds = $this->expandIdsWithDescendants($allowedLocationIds, $childrenMap);
    }

    if ($locationId > 0 && $includeChildren === 1) {
      $desc = $this->getDescendants($locationId, $childrenMap);
      $filters['location_ids'] = array_values(array_unique(array_merge([$locationId], $desc)));
    }

    $assets = $this->assetModel->getAssetsFiltered($filters, $allowedLocationIds);

    if ($locationId > 0 && is_array($allowedLocationIds) && !in_array($locationId, $allowedLocationIds, true)) {
      $assets = [];
    }

    $calcDays = function ($dateStr) {
      if (!$dateStr || $dateStr === '-') {
        return null;
      }
      try {
        $d     = new DateTime($dateStr);
        $today = new DateTime('today');
        return (int)$today->diff($d)->format('%r%a');
      } catch (Throwable $e) {
        return null;
      }
    };

    if ($w === 'soon') {
      $assets = array_values(array_filter($assets, function ($a) use ($calcDays) {
        $days = $calcDays($a->warranty_expiry ?? null);
        return $days !== null && $days >= 0 && $days <= 30;
      }));
    } elseif ($w === 'expired') {
      $assets = array_values(array_filter($assets, function ($a) use ($calcDays) {
        $days = $calcDays($a->warranty_expiry ?? null);
        return $days !== null && $days < 0;
      }));
    }

    $filename = 'assets_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, ['ID', 'Tag', 'النوع', 'الماركة', 'الموديل', 'Serial', 'الحالة', 'الموقع', 'انتهاء الضمان', 'أيام متبقية', 'ملاحظات'], ';', '"', '');

    foreach ($assets as $a) {
      $days = $calcDays($a->warranty_expiry ?? null);
      fputcsv($out, [
        $a->id ?? '',
        $a->asset_tag ?? '',
        $a->type ?? '',
        $a->brand ?? '',
        $a->model ?? '',
        $a->serial_no ?? '',
        $a->status ?? '',
        $a->location_name ?? '',
        $a->warranty_expiry ?? '',
        $days === null ? '' : $days,
        $a->notes ?? '',
      ], ';', '"', '');
    }

    fclose($out);
    exit;
  }

  private function getUserDisplayName(int $userId): string
  {
    if (isset($this->userModel) && method_exists($this->userModel, 'getUserById')) {
      $u = $this->userModel->getUserById($userId);
      if ($u) {
        $name = $u->name ?? ($u->full_name ?? ($u->username ?? ($u->email ?? '')));
        if (!empty($name)) {
          return $name;
        }
      }
    }

    return "مستخدم #{$userId}";
  }
}