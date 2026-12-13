<?php

if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
  require_once APPROOT . '/models/ActionLog.php';
}

if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
  require_once APPROOT . '/models/ActionLog.php';
}

class AssetsController extends Controller{
  
  private $assetLogModel;

  private $assetModel;
  private $userModel;
  private $locationModel;

  public function __construct()
  {
    $this->assetModel    = $this->model('Asset');
    $this->userModel     = $this->model('User');
    $this->locationModel = $this->model('Location');
    // ✅ Audit log (اختياري لو الملف موجود)
    $this->assetLogModel = null;
if (file_exists(APPROOT . '/models/AssetLog.php')) {
  $this->assetLogModel = $this->model('AssetLog');
}


    if (function_exists('requireLogin')) {
      requireLogin();
    }
  }

 public function index()
  {
    requireCan('assets.view', 'dashboard/index');
    $q                = trim($_GET['q'] ?? '');
    $status           = trim($_GET['status'] ?? '');
    $type             = trim($_GET['type'] ?? '');
    $locationId       = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;
    $includeChildren  = !empty($_GET['include_children']) ? 1 : 0;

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

    // جلب الأجهزة مع تطبيق صلاحيات المواقع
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

    $data = [
      'assets'        => $assets,
      'locations'     => $locationsForUser,
      'filters'       => $filters,
      'q'             => $q,
      'status'        => $status,
      'type'          => $type,
      'location_id'   => $locationId,
      'can_add_asset' => $this->canAddAssetsAnywhere() || $this->userHasAnyAddableLocation($childrenMap),
    ];

    $this->view('assets/index', $data);
  }

  public function add()
  {
    requireCan('assets.create', 'assets/index');
    $role = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');

    $canAssignCustody = (function_exists('isSuperAdmin') && isSuperAdmin())
      || (function_exists('can') && can('assets.assign'))
      || in_array($role, ['super_admin', 'superadmin', 'manager'], true);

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

      if (!$this->canAddAssetToLocation($locationId, $parentMap)) {
        flash('asset_msg', 'ليس لديك صلاحية لإضافة جهاز لهذا الموقع', 'alert alert-danger');
        redirect('index.php?page=assets/index');
        return;
      }

      $assignedTo = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : 0;
      if (!$canAssignCustody) {
        $assignedTo = (int)($_SESSION['user_id'] ?? 0);
      }

      $data = [
        'mac_address'     => trim($_POST['mac_address'] ?? ''),
        'host_name'       => trim($_POST['host_name'] ?? ''),
        'serial_no'       => trim($_POST['serial_no'] ?? ($_POST['serial'] ?? '')),
        'brand'           => trim($_POST['brand'] ?? ''),
        'model'           => trim($_POST['model'] ?? ''),
        'type'            => trim($_POST['type'] ?? ''),
        'purchase_date'   => !empty($_POST['purchase_date']) ? $_POST['purchase_date'] : null,
        'warranty_expiry' => !empty($_POST['warranty_expiry']) ? $_POST['warranty_expiry'] : null,
        'status'          => $_POST['status'] ?? 'Active',
        'location_id'     => $locationId > 0 ? $locationId : null,
        'assigned_to'     => $assignedTo > 0 ? $assignedTo : null,
        'notes'           => isset($_POST['notes']) ? trim($_POST['notes']) : null,
        'created_by'      => !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        'users_list'      => $users_list,
        'locations'       => $locationsForAdd,
        'asset_err'       => ''
      ];

      if (empty($data['type']) || empty($locationId)) {
        $data['asset_err'] = 'الرجاء تعبئة الحقول الأساسية (النوع/الموقع)';
      }

      if (!empty($data['asset_err'])) {
        $this->view('assets/add', $data);
        return;
      }

      // ✅ MAC normalize + validate + duplicate
      $mac = strtoupper(str_replace([' ', ':'], ['', '-'], trim($data['mac_address'] ?? '')));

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

    // ✅ GET: يولّد Tag جاهز للفورم
    $data = [
      'asset_tag'   => $this->generateUniqueAssetTag(),
      'serial_no'   => '',
      'brand'       => '',
      'model'       => '',
      'type'        => '',
      'location_id' => '',
      'assigned_to' => '',
      'users_list'  => $users_list,
      'locations'   => $locationsForAdd,
      'asset_err'   => ''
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

  // جلب الجهاز (مع اسم الموقع والموظف إن وجد)
  $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
  if (!$asset) {
    flash('asset_msg', 'الجهاز غير موجود', 'alert alert-danger');
    redirect('index.php?page=assets/index');
    return;
  }
$assignedName = '';
$assignedId = (int)($asset->assigned_to ?? 0);

if ($assignedId > 0) {
  // إذا عندك دالة getUserById في الموديل استخدمها
  if (method_exists($this->userModel, 'getUserById')) {
    $u = $this->userModel->getUserById($assignedId);
    $assignedName = $u->name ?? ($u->username ?? ($u->email ?? ''));
  } else {
    // fallback: نبحث داخل قائمة users (للـ superadmin/manager)
    $usersAll = [];
    if (function_exists('isSuperAdmin') && isSuperAdmin() && method_exists($this->userModel, 'getUsers')) {
      $usersAll = $this->userModel->getUsers();
    } elseif (function_exists('isManager') && isManager() && method_exists($this->userModel, 'getUsersByManager')) {
      $usersAll = $this->userModel->getUsersByManager((int)($_SESSION['user_id'] ?? 0));
    }
    foreach ($usersAll as $uu) {
      if ((int)($uu->id ?? 0) === $assignedId) {
        $assignedName = $uu->name ?? ($uu->username ?? ($uu->email ?? ''));
        break;
      }
    }
  }
}

  // صلاحيات العرض: نفس منطق الصفحة الرئيسية (مواقع مسموحة للمستخدم)
  $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
  [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

  $allowedLocationIds = $this->getAllowedLocationIdsForAssets();
  if (is_array($allowedLocationIds)) {
    $allowedLocationIds = $this->expandIdsWithDescendants($allowedLocationIds, $childrenMap);
    $locId = (int)($asset->location_id ?? 0);
    if ($locId > 0 && !in_array($locId, $allowedLocationIds, true)) {
      flash('asset_msg', 'ليس لديك صلاحية لعرض هذا الجهاز', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }
  }

  // رابط كامل للـ QR (يعرض صفحة التفاصيل)
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
  $baseUrl  = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $basePath;
  $qrUrl    = $baseUrl . '/index.php?page=assets/show&id=' . (int)$assetId;

  $logs = [];
if ($this->assetLogModel && method_exists($this->assetLogModel, 'getByAsset')) {
  $logs = $this->assetLogModel->getByAsset($assetId, 30);
}

$users = [];
if (function_exists('isSuperAdmin') && isSuperAdmin()) {
  $users = method_exists($this->userModel, 'getUsers') ? $this->userModel->getUsers() : [];
} elseif (function_exists('isManager') && isManager()) {
  $users = method_exists($this->userModel, 'getUsersByManager') ? $this->userModel->getUsersByManager((int)($_SESSION['user_id'] ?? 0)) : [];
}

$data = [
  'asset' => $asset,
  'qrUrl' => $qrUrl,
  'users' => $users,
  'logs'  => $logs,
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

    $assetLocationId = (int)($asset->location_id ?? 0);
    if (!$this->canEditAssetAtLocation($assetLocationId, $parentMap)) {
      flash('asset_msg', 'ليس لديك صلاحية لتعديل جهاز في هذا الموقع', 'alert alert-danger');
      redirect('index.php?page=assets/index');
      return;
    }

    $role = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');

    $canAssignCustody = (function_exists('isSuperAdmin') && isSuperAdmin())
      || (function_exists('can') && can('assets.assign'))
      || in_array($role, ['super_admin', 'superadmin', 'manager'], true);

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

      $_POST = filter_input_array(INPUT_POST, [
        'asset_tag'       => FILTER_UNSAFE_RAW,
        'serial_no'       => FILTER_UNSAFE_RAW,
        'mac_address'     => FILTER_UNSAFE_RAW,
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

      if (!$this->canAddAssetToLocation($newLocationId, $parentMap)) {
        flash('asset_msg', 'لا يمكنك نقل/تعديل جهاز إلى هذا الموقع (صلاحيات غير كافية)', 'alert alert-danger');
        redirect('index.php?page=assets/edit&id=' . $assetId);
        return;
      }

      if ($canAssignCustody) {
        $assignedTo = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : 0;
      } else {
        // الحفاظ على المستلم الحالي للجهاز إذا لم يملك المستخدم صلاحية تعيين/تغيير العهدة
        $assignedTo = (int)($asset->assigned_to ?? 0);
      }

      $postedTag = trim((string)($_POST['asset_tag'] ?? ''));
      $data = [
        'id'          => $assetId,
        'asset_tag'   => $postedTag !== '' ? $postedTag : (string)($asset->asset_tag ?? ''),
        'serial_no'   => trim((string)($_POST['serial_no'] ?? '')),
        'brand'       => trim((string)($_POST['brand'] ?? '')),
        'model'       => trim((string)($_POST['model'] ?? '')),
        'type'        => trim((string)($_POST['type'] ?? '')),
        'location_id' => $newLocationId > 0 ? $newLocationId : null,
        'assigned_to' => $assignedTo > 0 ? $assignedTo : null,
        'status'      => trim((string)($_POST['status'] ?? 'Active')),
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

        // 1) التسجيل في سجل الجهاز الداخلي (AssetLog)
        if ($this->assetLogModel && method_exists($this->assetLogModel, 'add')) {
          $uid = (int)($_SESSION['user_id'] ?? 0);
          try {
            $this->assetLogModel->add((int)$assetId, $uid > 0 ? $uid : null, $action, $details);
          } catch (Throwable $e) {}
        }

        // 2) التسجيل في سجل التدقيق العام بنظام (قبل / بعد)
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
      } else {
        die('خطأ في التعديل');
      }
    }

    $data = [
      'id'          => $assetId,
      'asset_tag'   => $asset->asset_tag ?? '',
      'serial_no'   => $asset->serial_no ?? '',
      'brand'       => $asset->brand ?? '',
      'model'       => $asset->model ?? '',
      'type'        => $asset->type ?? '',
      'location_id' => $asset->location_id ?? '',
      'assigned_to' => $asset->assigned_to ?? '',
      'status'      => $asset->status ?? 'Active',
      'users_list'  => $users_list,
      'locations'   => $locationsForEdit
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

    $locId = (int)($asset->location_id ?? 0);
    if (!$this->canDeleteAssetAtLocation($locId, $parentMap)) {
      flash('asset_msg', 'ليس لديك صلاحية لحذف جهاز في هذا الموقع', 'alert alert-danger');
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
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $myAssets = method_exists($this->assetModel, 'getAssetsByUserId') ? $this->assetModel->getAssetsByUserId($userId) : [];
    $data = ['assets' => $myAssets];
    $this->view('assets/my_assets', $data);
  }

  /* =========================
   * ✅ طباعة (قائمة + ملصقات)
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

    $data = [
      'assets'  => $assets,
      'filters' => $filters,
      'mode'    => 'list'
    ];
    $this->view('assets/print', $data);
  }

  public function print_labels()
  {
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

    $data = [
      'assets'  => $assets,
      'filters' => $filters,
      'mode'    => 'labels'
    ];
    $this->view('assets/print', $data);
  }
  public function generate_tag()
{
  requireLogin();

  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['tag' => $this->generateUniqueAssetTag()]);
  exit;
}

public function assign()
{
  requireLogin();

  if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php?page=assets/index');
    return;
  }

  $assetId = (int)($_POST['asset_id'] ?? 0);
  $userId  = (int)($_POST['user_id'] ?? 0);

  if ($assetId <= 0 || $userId <= 0) {
    flash('asset_msg', 'بيانات غير صحيحة', 'alert alert-danger');
    redirect('index.php?page=assets/show&id=' . $assetId);
    return;
  }

  // نجيب بيانات الجهاز قبل التعديل (للتسجيل)
  $asset = $this->assetModel->getById($assetId);

  // هنا لازم عندك update/تحديث عام
  // إذا عندك دالة مخصصة في الموديل (assignTo) استخدمها بدل update
  $ok = $this->assetModel->update([
    'id' => $assetId,
    'assigned_to' => $userId,
    // اترك باقي الحقول كما هي أو حسب دالة update عندك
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
  requireLogin();

  if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php?page=assets/index');
    return;
  }

  $assetId = (int)($_POST['asset_id'] ?? 0);
  if ($assetId <= 0) {
    redirect('index.php?page=assets/index');
    return;
  }

  $oldAsset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
  $prevUser = '';
  if ($oldAsset && !empty($oldAsset->assigned_to)) {
    $prevUser = ' (كان بعهدة: ' . $this->getUserDisplayName((int)$oldAsset->assigned_to) . ')';
  }

  $ok = $this->assetModel->update([
    'id' => $assetId,
    'assigned_to' => null,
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
  requireCan('reports.export', 'assets/index');
  // Debug مؤقت
  ini_set('display_errors', 1);
  error_reporting(E_ALL);
  echo "exportXlsx reached ✅<br>";

  // تأكد من تسجيل الدخول (اذا عندك)
  if (function_exists('requireLogin')) { requireLogin(); }

  $autoload = APPROOT . '/../vendor/autoload.php';
  echo "autoload path: " . $autoload . "<br>";
  echo "autoload exists? " . (file_exists($autoload) ? "YES" : "NO") . "<br>";
  exit;
}


  /* ==========================
   * Helpers (صلاحيات + مواقع)
   * ========================== */

  private function canAddAssetsAnywhere()
  {
    $role = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
    return in_array($role, ['superadmin', 'manager'], true);
  }

  private function getAllowedLocationIdsForAssets()
  {
    $role = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
    if (in_array($role, ['superadmin', 'manager'], true)) return null;

    if (!class_exists('Database')) return [];

    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) return [];

    try {
      $db = new Database();
      $db->query("
        SELECT DISTINCT location_id
        FROM locations_permissions
        WHERE (user_id = :uid OR role = :role)
          AND (can_manage=1 OR can_add_children=1 OR can_edit=1 OR can_delete=1)
      ");
      $db->bind(':uid', $uid);
      $db->bind(':role', $role);
      $rows = $db->resultSet();

      $ids = [];
      foreach ($rows as $r) $ids[] = (int)$r->location_id;
      return array_values(array_unique($ids));
    } catch (Exception $e) {
      return [];
    }
  }

  private function getAddableLocationIdsForUser()
  {
    if (function_exists('isSuperAdmin') && isSuperAdmin()) return null;

    $role = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
    if (in_array($role, ['super_admin', 'superadmin', 'manager'], true)) return null;

    // 1) التحقق أولاً من نطاق المواقع في نظام الصلاحيات الجديد (RBAC)
    if (function_exists('getAllowedLocationIds')) {
      $allowedLocs = getAllowedLocationIds();
      // null تعني أن الدور مصرح له بكل المواقع (scope_mode = all)
      if ($allowedLocs === null) {
        return null;
      }
      // إذا كان للدور مواقع محددة في المصفوفة (scope_mode = locations)
      if (is_array($allowedLocs) && !empty($allowedLocs)) {
        return array_values(array_unique(array_map('intval', $allowedLocs)));
      }
    }

    // 2) التوافق العكسي مع جدول locations_permissions القديم إن وجدت صلاحيات مخصصة عليه
    if (!class_exists('Database')) return [];

    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) return [];

    try {
      $db = new Database();
      $db->query("
        SELECT DISTINCT location_id
        FROM locations_permissions
        WHERE (user_id = :uid OR role = :role)
          AND (can_manage = 1 OR can_add_children = 1)
      ");
      $db->bind(':uid', $uid);
      $db->bind(':role', $role);
      $rows = $db->resultSet() ?: [];

      $ids = [];
      foreach ($rows as $r) {
        $ids[] = (int)$r->location_id;
      }
      return array_values(array_unique($ids));
    } catch (Throwable $e) {
      return [];
    }
  }

  private function userHasAnyAddableLocation($childrenMap)
  {
    $ids = $this->getAddableLocationIdsForUser();
    if ($ids === null) return true;
    if (!is_array($ids) || count($ids) === 0) return false;
    $ids = $this->expandIdsWithDescendants($ids, $childrenMap);
    return count($ids) > 0;
  }

  // ✅ السماح إذا عنده صلاحية على الموقع نفسه أو على أحد الآباء
  private function canAddAssetToLocation($locationId, $parentMap)
  {
    $locationId = (int)$locationId;
    if ($locationId <= 0) return false;

    if (function_exists('isSuperAdmin') && isSuperAdmin()) return true;

    $role = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
    if (in_array($role, ['super_admin', 'superadmin', 'manager'], true)) return true;

    // 1) التحقق عبر نطاق المواقع في نظام الصلاحيات الجديد (RBAC)
    if (function_exists('getAllowedLocationIds')) {
      $allowedLocs = getAllowedLocationIds();
      // null تعني أن الدور مصرح له بكل المواقع
      if ($allowedLocs === null) {
        return true;
      }
      if (is_array($allowedLocs) && !empty($allowedLocs)) {
        return in_array($locationId, array_map('intval', $allowedLocs), true);
      }
    }

    // 2) التوافق العكسي مع صلاحيات المواقع القديمة إن وجدت
    if (function_exists('canManageLocation')) {
      if (canManageLocation($locationId, 'add') || canManageLocation($locationId, 'manage')) return true;

      foreach ($this->getAncestors($locationId, $parentMap) as $anc) {
        if (canManageLocation($anc, 'add') || canManageLocation($anc, 'manage')) return true;
      }
    }

    return false;
  }

  private function canEditAssetAtLocation($locationId, $parentMap)
  {
    $locationId = (int)$locationId;
    if ($locationId <= 0) return false;

    if (function_exists('isSuperAdmin') && isSuperAdmin()) return true;

    $role = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
    if (in_array($role, ['super_admin', 'superadmin', 'manager'], true)) return true;

    // 1) التحقق عبر نطاق المواقع في نظام الصلاحيات الجديد (RBAC)
    if (function_exists('getAllowedLocationIds')) {
      $allowedLocs = getAllowedLocationIds();
      // null تعني أن الدور مصرح له بكل المواقع
      if ($allowedLocs === null) {
        return true;
      }
      if (is_array($allowedLocs) && !empty($allowedLocs)) {
        return in_array($locationId, array_map('intval', $allowedLocs), true);
      }
    }

    // 2) التوافق العكسي مع صلاحيات المواقع القديمة إن وجدت
    if (function_exists('canManageLocation')) {
      if (canManageLocation($locationId, 'edit') || canManageLocation($locationId, 'manage')) return true;

      foreach ($this->getAncestors($locationId, $parentMap) as $anc) {
        if (canManageLocation($anc, 'edit') || canManageLocation($anc, 'manage')) return true;
      }
    }

    return false;
  }
  private function canDeleteAssetAtLocation($locationId, $parentMap)
  {
    $locationId = (int)$locationId;
    if ($locationId <= 0) return false;

    $role = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
    if (in_array($role, ['superadmin', 'manager'], true)) return true;

    if (function_exists('canManageLocation')) {
      if (canManageLocation($locationId, 'delete') || canManageLocation($locationId, 'manage')) return true;

      foreach ($this->getAncestors($locationId, $parentMap) as $anc) {
        if (canManageLocation($anc, 'delete') || canManageLocation($anc, 'manage')) return true;
      }
    }
    return false;
  }

  private function buildLocationMaps($locations)
  {
    $childrenMap = [];
    $parentMap = [];
    foreach ($locations as $l) {
      $id = (int)$l->id;
      $pid = !empty($l->parent_id) ? (int)$l->parent_id : 0;
      $parentMap[$id] = $pid;
      if (!isset($childrenMap[$pid])) $childrenMap[$pid] = [];
      $childrenMap[$pid][] = $id;
    }
    return [$childrenMap, $parentMap];
  }

  private function getDescendants($rootId, $childrenMap)
  {
    $rootId = (int)$rootId;
    $out = [];
    $queue = [$rootId];
    while (!empty($queue)) {
      $cur = array_shift($queue);
      if (!isset($childrenMap[$cur])) continue;
      foreach ($childrenMap[$cur] as $child) {
        $out[] = (int)$child;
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
      if ($id <= 0) continue;
      $set[$id] = true;
      foreach ($this->getDescendants($id, $childrenMap) as $d) {
        $set[(int)$d] = true;
      }
    }
    return array_map('intval', array_keys($set));
  }

  private function getAncestors($id, $parentMap)
  {
    $id = (int)$id;
    $out = [];
    $seen = [];
    while (isset($parentMap[$id]) && (int)$parentMap[$id] > 0) {
      $id = (int)$parentMap[$id];
      if (isset($seen[$id])) break;
      $seen[$id] = true;
      $out[] = $id;
    }
    return $out;
  }

 private function generateUniqueAssetTag(): string
{
  // AST-20260103-182112-A1B2
  for ($i = 0; $i < 10; $i++) {
    $rand = strtoupper(bin2hex(random_bytes(2)));
    $tag  = 'AST-' . date('Ymd-His') . '-' . $rand;

    // لو عندك دالة في الموديل تفحص وجود التاق
    if (method_exists($this->assetModel, 'assetTagExists')) {
      if (!$this->assetModel->assetTagExists($tag)) return $tag;
    } else {
      // إذا ما عندك فحص، رجّعه (التصادم شبه مستحيل)
      return $tag;
    }
  }
  return 'AST-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

private function logAssetAction(int $assetId, string $action, ?string $details = null, $assetSnapshot = null): void
{
  $userId = (int)($_SESSION['user_id'] ?? 0);

  // 1) التسجيل في سجل الجهاز الخاص (AssetLog)
  if ($this->assetLogModel && method_exists($this->assetLogModel, 'add')) {
    try {
      $this->assetLogModel->add($assetId, $userId > 0 ? $userId : null, $action, $details);
    } catch (Throwable $e) {}
  }

  // 2) التسجيل في صفحة الإجراءات العامة (ActionLog)
  if (!class_exists('ActionLog')) {
    return;
  }

  try {
    $assetObj = $assetSnapshot;
    if (!$assetObj && $assetId > 0 && method_exists($this->assetModel, 'getAssetById')) {
      $assetObj = $this->assetModel->getAssetById($assetId);
    }

    // اسم واضح للجهاز يجمع الماركة والموديل والتاق
    $brand = trim((string)($assetObj->brand ?? ''));
    $model = trim((string)($assetObj->model ?? ''));
    $type  = trim((string)($assetObj->type ?? ''));
    $tag   = trim((string)($assetObj->asset_tag ?? ''));

    $titleParts = array_filter([$brand, $model]);
    $baseTitle  = !empty($titleParts) ? implode(' ', $titleParts) : ($type !== '' ? $type : "جهاز #{$assetId}");
    $itemName   = $tag !== '' ? "{$baseTitle} [{$tag}]" : $baseTitle;

    // جلب اسم الموقع
    $locId   = !empty($assetObj->location_id) ? (int)$assetObj->location_id : null;
    $locName = trim((string)($assetObj->location_name ?? ''));
    if ($locId && $locName === '' && method_exists($this->locationModel, 'getLocationById')) {
      $locRow = $this->locationModel->getLocationById($locId);
      if ($locRow) {
        $locName = (string)($locRow->name_ar ?? $locRow->name ?? "#{$locId}");
      }
    }

    // توحيد نوع الحركة مع صفحة الإجراءات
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
    // لا نكسر العملية الأساسية لو فشل التسجيل
  }
}

private function buildAssetUpdateDetails($oldAsset, array $newData, array $locationsAll): string
{
  $locMap = [];
  foreach ($locationsAll as $l) {
    $locMap[(int)($l->id ?? 0)] = $l->name_ar ?? ($l->name ?? ('موقع#'.(int)($l->id ?? 0)));
  }

  $pairs = [
    'asset_tag'      => 'Tag',
    'type'           => 'النوع',
    'brand'          => 'الماركة',
    'model'          => 'الموديل',
    'serial_no'      => 'Serial',
    'mac_address' => 'MAC',
    'host_name' => 'Host Name',
    'status'         => 'الحالة',
    'purchase_date'  => 'تاريخ الشراء',
    'warranty_expiry'=> 'انتهاء الضمان',
    'notes'          => 'ملاحظات',
    'location_id'    => 'الموقع',
    'assigned_to'    => 'المستلم',
  ];

  $changes = [];
  foreach ($pairs as $k => $label) {
    $oldVal = $oldAsset->$k ?? null;
    $newVal = $newData[$k] ?? null;

    // تنظيف
    $oldVal = is_string($oldVal) ? trim($oldVal) : $oldVal;
    $newVal = is_string($newVal) ? trim($newVal) : $newVal;

    // أسماء الموقع بدل ID
    if ($k === 'location_id') {
      $oldVal = $locMap[(int)$oldVal] ?? (string)(int)$oldVal;
      $newVal = $locMap[(int)$newVal] ?? (string)(int)$newVal;
    }

    if ((string)$oldVal !== (string)$newVal) {
      $changes[] = "{$label}: {$oldVal} → {$newVal}";
    }
  }

  if (empty($changes)) return "تم حفظ التعديل بدون تغييرات واضحة";
  return implode(" | ", $changes);
}

public function exportCsv()
{
  requireCan('reports.export', 'assets/index');
    // لو عندك requireLogin استخدمه
    if (function_exists('requireLogin')) {
        requireLogin();
    }

    // نفس فلاتر صفحة الأجهزة
    $filters = [
        'location_id' => $_GET['location_id'] ?? 0,
        'q'           => $_GET['q'] ?? '',
        'include_children' => !empty($_GET['include_children']) ? 1 : 0,
    ];

    $w = $_GET['w'] ?? ($_GET['warranty'] ?? ''); // soon | expired | (فارغ)

    // صلاحيات المواقع (إذا عندك دالة/منطق جاهز استخدمه)
    // إذا ما عندك، خله null عشان يجيب الكل
    $allowedLocationIds = null;

    $assets = $this->assetModel->getAssetsFiltered($filters, $allowedLocationIds);

    // فلترة الضمان (soon/expired)
    $calcDays = function ($dateStr) {
        if (!$dateStr || $dateStr === '-' ) return null;
        try {
            $d = new DateTime($dateStr);
            $today = new DateTime('today');
            return (int)$today->diff($d)->format('%r%a');
        } catch (Throwable $e) {
            return null;
        }
    };

    if ($w === 'soon') {
        $assets = array_values(array_filter($assets, function($a) use ($calcDays){
            $days = $calcDays($a->warranty_expiry ?? null);
            return $days !== null && $days >= 0 && $days <= 30;
        }));
    } elseif ($w === 'expired') {
        $assets = array_values(array_filter($assets, function($a) use ($calcDays){
            $days = $calcDays($a->warranty_expiry ?? null);
            return $days !== null && $days < 0;
        }));
    }

    // CSV headers (مع BOM عشان العربي يطلع مضبوط في Excel)
    $filename = 'assets_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM

    fputcsv($out, [ 'ID','Tag','النوع','الماركة','الموديل','Serial','الحالة','الموقع','انتهاء الضمان','أيام متبقية','ملاحظات' ], ';');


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
  // 1) إذا موديل اليوزر عنده getUserById
  if (isset($this->userModel) && method_exists($this->userModel, 'getUserById')) {
    $u = $this->userModel->getUserById($userId);
    if ($u) {
      $name = $u->name ?? ($u->full_name ?? ($u->username ?? ($u->email ?? '')));
      if (!empty($name)) return $name;
    }
  }

  // 2) fallback (لو ما عندك getUserById): اعرض رقم المستخدم بشكل لطيف
  return "مستخدم #{$userId}";
}

// ✅ Alias عشان الرابط يكون: assets/exportcsv
private function exportCsvFallback(): void
{
  // نفس فلاتر index()
  $filters = [
    'location_id'      => isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0,
    'q'                => trim($_GET['q'] ?? ''),
    'include_children' => !empty($_GET['include_children']) ? 1 : 0,
  ];

  // جهّز locations + الصلاحيات + include_children مثل index()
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

  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="assets_export.csv"');

  $out = fopen('php://output', 'w');

  // BOM عشان Excel بالعربي
  fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

  foreach ($assets as $a) {
  fputcsv($out, [
    $a->id ?? '',
    $a->asset_tag ?? '',
    $a->host_name ?? '',
    $a->mac_address ?? '',
    $a->type ?? '',
    $a->brand ?? '',
    $a->model ?? '',
    $a->serial_no ?? '',
    $a->warranty_expiry ?? '',
    $a->status ?? '',
    $a->location_name ?? '',
    $a->notes ?? '',
  ], ';');
}



  foreach ($assets as $a) {
    $days = 30; // قرب انتهاء الضمان (30 يوم)

    fputcsv($out, [
  $a->id ?? '',
  $a->asset_tag ?? '',
  $a->type ?? '',
  $a->brand ?? '',
  $a->model ?? '',
  $a->serial_no ?? '',
  $a->warranty_expiry ?? '',
  $a->status ?? '',
  $a->location_name ?? '',
  $a->notes ?? '',
], ';');


  }

  fclose($out);
  exit;
}




}
