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

    $q               = trim($_GET['q'] ?? '');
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

    // جلب الأجهزة مع تطبيق صلاحيات المواقع والعهدة
    $assets = method_exists($this->assetModel, 'getAssetsFiltered')
      ? $this->assetModel->getAssetsFiltered($filters, $allowedLocationIds)
      : [];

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

    $data = [
      'assets'        => $assets,
      'locations'     => $locationsForUser,
      'filters'       => $filters,
      'q'             => $q,
      'status'        => $status,
      'type'          => $type,
      'location_id'   => $locationId,
      'can_add_asset' => $canCreate && ($this->canAddAssetsAnywhere() || $this->userHasAnyAddableLocation($childrenMap)),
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
        flash('asset_msg', 'ليس لديك صلاحية لإضافة جهاز لهذا الموقع', 'alert alert-danger');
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

      if (empty($data['type']) || empty($locationId)) {
        $data['asset_err'] = 'الرجاء تعبئة الحقول الأساسية (النوع/الموقع)';
      }

      if (!empty($data['asset_err'])) {
        $this->view('assets/add', $data);
        return;
      }

      // MAC normalize + validate + duplicate
      $mac = strtoupper(str_replace([' ', ':'], ['', '-'], trim((string)($data['mac_address'] ?? ''))));

      if ($mac !== '' && !preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $mac)) {
        $data['mac_err']   = 'صيغة MAC غير صحيحة (مثال: AA-BB-CC-DD-EE-FF)';
        $data['asset_err'] = 'تحقق من البيانات المدخلة';
      } else {
        $data['mac_address'] = $mac;
        if ($mac !== '' && $this->assetModel->macExists($mac)) {
          $data['mac_err']   = 'هذا الـ MAC مسجل مسبقًا على جهاز آخر';
          $data['asset_err'] = 'تحقق من البيانات المدخلة';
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

          $data['asset_err'] = 'حدث خطأ أثناء الإضافة في قاعدة البيانات';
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

      $data['asset_err'] = 'تعذر توليد Tag فريد، حاول مرة أخرى';
      $this->view('assets/add', $data);
      return;
    }

    // GET: يولّد Tag جاهز للفورم
    $data = [
      'asset_tag'          => $this->generateUniqueAssetTag(),
      'serial_no'          => '',
      'brand'              => '',
      'model'              => '',
      'type'               => '',
      'location_id'        => '',
      'assigned_to'        => '',
      'users_list'         => $users_list,
      'locations'          => $locationsForAdd,
      'can_assign_custody' => $canAssignCustody,
      'asset_err'          => '',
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
      flash('asset_msg', 'معرّف الجهاز غير صحيح', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
    if (!$asset) {
      flash('asset_msg', 'الجهاز غير موجود', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    // التحقق من نطاق المواقع والعهدة على مستوى السجل
    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', 'ليس لديك صلاحية لعرض هذا الجهاز', 'alert alert-danger');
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
      flash('asset_msg', 'الجهاز غير موجود', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    // التحقق من أحقية الوصول لهذا الجهاز ضمن النطاق
    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', 'ليس لديك صلاحية لتعديل هذا الجهاز', 'alert alert-danger');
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
        flash('asset_msg', 'لا يمكنك نقل/تعديل جهاز إلى هذا الموقع (صلاحيات غير كافية)', 'alert alert-danger');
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

        flash('asset_msg', 'تم تحديث بيانات الجهاز');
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
    ];

    $this->view('assets/edit', $data);
  }

  public function delete()
  {
    requireCan('assets.delete', 'assets/index');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      flash('asset_msg', 'طريقة طلب غير صحيحة للحذف', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }
    verify_csrf('index.php?page=assets/index');

    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) {
      flash('asset_msg', 'معرّف جهاز غير صالح', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($id) : null;
    if (!$asset) {
      flash('asset_msg', 'الجهاز غير موجود', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', 'ليس لديك صلاحية لحذف هذا الجهاز', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    if ($this->assetModel->delete($id)) {
      $tag     = (string)($asset->asset_tag ?? '');
      $type    = (string)($asset->type ?? '');
      $details = "حذف جهاز نهائياً | Tag: {$tag} | النوع: {$type}";
      $this->logAssetAction((int)$id, 'delete', $details, $asset);

      flash('asset_msg', 'تم حذف الجهاز');
    } else {
      flash('asset_msg', 'فشل الحذف، حاول مرة أخرى', 'alert alert-danger');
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
      flash('asset_msg', 'بيانات غير صحيحة', 'alert alert-danger');
      redirect('index.php?page=assets/show&id=' . $assetId);
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
    if (!$asset) {
      flash('asset_msg', 'الجهاز غير موجود', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', 'ليس لديك صلاحية لتسليم هذا الجهاز', 'alert alert-danger');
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
    ]);

    if ($ok) {
      $empName = $this->getUserDisplayName($userId);
      $details = "تسليم الجهاز للموظف: {$empName} | AssetID={$assetId} | UserID={$userId}";
      $this->logAssetAction($assetId, 'assign', $details);

      flash('asset_msg', 'تم تسليم الجهاز');
    } else {
      flash('asset_msg', 'فشل تسليم الجهاز', 'alert alert-danger');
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
      flash('asset_msg', 'الجهاز غير موجود', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($oldAsset, $childrenMap)) {
      flash('asset_msg', 'ليس لديك صلاحية لإلغاء تسليم هذا الجهاز', 'alert alert-danger');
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
    ]);

    if ($ok) {
      $details = "إخلاء عهدة وإلغاء تسليم الجهاز{$prevUser}";
      $this->logAssetAction($assetId, 'unassign', $details, $oldAsset);

      flash('asset_msg', 'تم إلغاء تسليم الجهاز');
    } else {
      flash('asset_msg', 'فشل إلغاء التسليم', 'alert alert-danger');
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

    fputcsv($out, ['ID', 'Tag', 'النوع', 'الماركة', 'الموديل', 'Serial', 'الحالة', 'الموقع', 'انتهاء الضمان', 'أيام متبقية', 'ملاحظات'], ';');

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
      ], ';');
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