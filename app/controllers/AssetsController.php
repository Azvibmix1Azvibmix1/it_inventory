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
      redirect(url('login'));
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
      // تنبيهات التوزيع عند تفعيل فلتر calert فقط (بدون لوحة نظرة عامة بالكتالوج)
      if (($catalogFilters['alert'] ?? '') !== '') {
        try {
          $this->attachDistributionAlerts($allSpecs);
        } catch (Throwable $e) {
          error_log('[AssetsController::index distribution] ' . $e->getMessage());
        }
      }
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
      'can_labs'        => !function_exists('can') || can('labs.view'),
      'can_classrooms'  => !function_exists('can') || can('classrooms.view'),
      'can_places'      => !function_exists('can') || can('warehouses_offices.view'),
      'can_assets'      => !function_exists('can') || can('assets.view'),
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
      verify_csrf(url('assets/index'));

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
        redirect(url('assets/index'));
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

            $details = "تمت إضافة جهاز | Tag={$finalTag} | Type={$data['type']} | LocationID={$locationId}";
            $this->logAssetAction((int)$newId, 'create', $details);

            redirect(url('assets/show', ['id' => '']) . (int)$newId);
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


  /**
   * قطع الغيار المتوافقة المؤكدة مع نوع جهاز.
   * ما تطلع إلا بصلاحية قطع الغيار، وضمن نطاق مواقع المستخدم.
   */
  private function compatPartsForSpec(int $specId): array
  {
    if ($specId <= 0 || (function_exists('can') && !can('spare_parts.view'))) {
      return [];
    }
    try {
      if (!class_exists('SparePart') && defined('APPROOT')
          && is_file(APPROOT . '/models/SparePart.php')) {
        require_once APPROOT . '/models/SparePart.php';
      }
      if (!class_exists('SparePart')) {
        return [];
      }
      $model = new SparePart();
      if (!method_exists($model, 'getCompatPartsForSpec')) {
        return [];
      }
      $allowed = SparePart::scopedLocationIds();
      $parts = $model->getCompatPartsForSpec($specId, $allowed);
      foreach ($parts as $part) {
        $cat = SparePart::normalizeCategory($part->category ?? '');
        $part->category_key = $cat !== '' ? $cat : 'other';
        $part->specs_summary = SparePart::specSummary($part->category_key, $part->specs ?? null);
      }
      return $parts;
    } catch (Throwable $e) {
      error_log('[AssetsController::compatPartsForSpec] ' . $e->getMessage());
      return [];
    }
  }

  /** صفحة مسح باركود الجهاز بالجوال */
  public function scan()
  {
    requireCan('assets.view', 'dashboard/index');
    requireCan('assets.scan', 'assets/index');
    $users = [];
    if ($this->userCanAssignCustody() && method_exists($this->userModel, 'getUsers')) {
      try {
        $users = array_values(array_filter((array)$this->userModel->getUsers(),
          static fn($u) => (int)($u->is_active ?? 1) === 1));
      } catch (Throwable $e) { $users = []; }
    }
    $this->view('assets/scan', [
      'users' => $users,
      'can_assign' => $this->userCanAssignCustody(),
      'can_edit' => !function_exists('can') || can('assets.edit'),
      'can_ticket' => function_exists('can') && can('tickets.create'),
      'can_locations' => function_exists('can') && can('locations.view'),
    ]);
  }

  /** بحث جهاز برمز ممسوح: رابط QR أو رقم عهدة أو رقم تسلسلي، ضمن النطاق فقط */
  public function scanLookup()
  {
    requireCan('assets.view', 'dashboard/index');
    requireCan('assets.scan', 'assets/index');
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      http_response_code(405);
      echo json_encode(['ok' => false, 'message' => t('device_scan_invalid')]);
      return;
    }
    if (function_exists('verify_csrf')) verify_csrf(url('assets/scan'));
    $code = trim((string)($_POST['code'] ?? ''));
    $code = mb_substr($code, 0, 500);
    if ($code === '') {
      echo json_encode(['ok' => false, 'message' => t('device_scan_enter_code')]);
      return;
    }
    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap] = $this->buildLocationMaps($locationsAll);
    $asset = null;
    // رابط ملصق النظام: assets/show?id=N أو ?page=assets/show&id=N
    if (preg_match('/assets\/show[^0-9]*[?&]id=(\d+)/i', $code, $m)
        || preg_match('/[?&]page=assets%2Fshow[^0-9]*[?&]id=(\d+)/i', $code, $m)
        || preg_match('/[?&]id=(\d+)(?:&|$)/', $code, $m) && stripos($code, 'asset') !== false) {
      $candidate = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById((int)$m[1]) : null;
      if ($candidate && $this->canAccessAsset($candidate, $childrenMap)) $asset = $candidate;
    }
    if (!$asset) {
      $allowed = $this->getAllowedLocationIdsForAssets();
      if (is_array($allowed)) $allowed = $this->expandIdsWithDescendants($allowed, $childrenMap);
      $rows = [];
      // MAC بفواصل مختلفة (AA-BB مقابل AA:BB) يجب أن يطابق المحفوظ:
      // جرّب صيغ الفواصل بالبحث، وقارن بعد حذف الفواصل.
      $searchCodes = [$code];
      $hexOnly = preg_replace('/[^0-9a-fA-F]/', '', $code);
      if (strlen((string)$hexOnly) === 12 && preg_match('/^[0-9a-fA-F:.-]+$/', $code)) {
        $pairs = str_split(strtolower((string)$hexOnly), 2);
        $searchCodes[] = implode(':', $pairs);
        $searchCodes[] = implode('-', $pairs);
        $searchCodes = array_values(array_unique($searchCodes));
      }
      try {
        $seenRowIds = [];
        foreach ($searchCodes as $searchCode) {
          $found = method_exists($this->assetModel, 'getAssetsFiltered')
            ? (array)$this->assetModel->getAssetsFiltered(['q' => $searchCode], $allowed) : [];
          foreach ($found as $foundRow) {
            $rid = (int)($foundRow->id ?? 0);
            if ($rid > 0 && isset($seenRowIds[$rid])) continue;
            $seenRowIds[$rid] = true;
            $rows[] = $foundRow;
          }
        }
      } catch (Throwable $e) { $rows = []; }
      $norm = static function ($v) {
        $v = mb_strtolower(trim((string)$v));
        // عنوان MAC: الفواصل لا تفرق
        if (preg_match('/^[0-9a-f]{2}([:.-][0-9a-f]{2}){5}$/', $v)) {
          $v = str_replace([':', '-', '.'], '', $v);
        }
        return $v;
      };
      $matches = [];
      foreach ($rows as $row) {
        foreach (['asset_tag','serial_no','mac_address','host_name'] as $field) {
          if ($norm($row->$field ?? '') === $norm($code) && $norm($code) !== '') { $matches[] = $row; break; }
        }
      }
      // رقم داخلي وحده يقبل فقط إن طابق معرّفاً ظاهراً للمستخدم
      if (!$matches && ctype_digit($code)) {
        $candidate = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById((int)$code) : null;
        if ($candidate && $this->canAccessAsset($candidate, $childrenMap)) $matches[] = $candidate;
      }
      if (count($matches) > 1) {
        echo json_encode(['ok' => false, 'message' => t('device_scan_multiple'), 'count' => count($matches)]);
        return;
      }
      $asset = $matches[0] ?? null;
    }
    if (!$asset) {
      echo json_encode(['ok' => false, 'message' => t('device_scan_not_found')]);
      return;
    }
    $id = (int)$asset->id;
    $logs = [];
    if ($this->assetLogModel && method_exists($this->assetLogModel, 'getByAsset')) {
      try {
        foreach ((array)$this->assetLogModel->getByAsset($id, 8) as $log) {
          $logs[] = [
            'action' => (string)($log->action ?? ''),
            'details' => (string)($log->details ?? ''),
            'user' => (string)($log->user_name ?? $log->name ?? ''),
            'at' => (string)($log->created_at ?? ''),
          ];
        }
      } catch (Throwable $e) { $logs = []; }
    }
    echo json_encode(['ok' => true, 'asset' => [
      'id' => $id,
      'tag' => (string)($asset->asset_tag ?? ''),
      'serial' => (string)($asset->serial_no ?? ''),
      'name' => trim((string)($asset->brand ?? '') . ' ' . (string)($asset->model ?? '')) ?: (string)($asset->type ?? ''),
      'type' => (string)($asset->type ?? ''),
      'status' => ['Active' => t('assets_status_active'), 'Repair' => t('assets_status_repair'),
        'Inactive' => t('assets_status_inactive'), 'Lost' => t('assets_status_lost')]
        [(string)($asset->status ?? '')] ?? (string)($asset->status ?? ''),
      'location' => (string)($asset->location_name ?? ''),
      'location_id' => (int)($asset->location_id ?? 0),
      'assigned' => (string)($asset->assigned_name ?? ''),
      'assigned_id' => (int)($asset->assigned_to ?? 0),
      'warranty' => (string)($asset->warranty_expiry ?? ''),
      'show_url' => url('assets/show', ['id' => $id]),
      'edit_url' => url('assets/edit', ['id' => $id]),
      'ticket_url' => url('tickets/add', ['asset_id' => $id]),
      'label_url' => url('assets/labels', ['id' => $id]),
      'location_url' => url('locations/index'),
      'logs' => $logs,
    ]], JSON_UNESCAPED_UNICODE);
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
      redirect(url('assets/index'));
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
    if (!$asset) {
      flash('asset_msg', t('msg_asset_not_found'), 'alert alert-danger');
      redirect(url('assets/index'));
      return;
    }

    // التحقق من نطاق المواقع والعهدة على مستوى السجل
    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', t('msg_asset_no_perm_view'), 'alert alert-danger');
      redirect(url('assets/index'));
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
    $qrUrl    = absoluteUrl('assets/show', ['id' => (int)$assetId]);

    $logs = [];
    if ($this->assetLogModel && method_exists($this->assetLogModel, 'getByAsset')) {
      $logs = $this->assetLogModel->getByAsset($assetId, 30);
    }

    $canAssignCustody = $this->userCanAssignCustody();
    $users = [];
    if ($canAssignCustody && method_exists($this->userModel, 'getUsers')) {
      $users = $this->userModel->getUsers();
    }

    $assetSpecId = (int)($asset->spec_id ?? 0);
    $custodyPending = null;
    $custodyModel = $this->custodyTransferModel();
    if ($custodyModel) {
      $custodyPending = $custodyModel->pendingForAsset($assetId);
      if ($custodyPending) {
        $custodyPending->from_name = $this->getUserDisplayName((int)$custodyPending->from_user_id);
        $custodyPending->to_name = (int)($custodyPending->to_user_id ?? 0) > 0
          ? $this->getUserDisplayName((int)$custodyPending->to_user_id) : '';
        $custodyPending->manager_name = $this->getUserDisplayName((int)$custodyPending->manager_id);
      }
    }
    $data = [
      'asset'        => $asset,
      'custody_pending' => $custodyPending,
      'qrUrl'        => $qrUrl,
      'users'        => $users,
      'logs'         => $logs,
      'assignedName' => $assignedName,
      'compat_parts' => $this->compatPartsForSpec($assetSpecId),
      'can_spare_parts' => !function_exists('can') || can('spare_parts.view'),
      'compat_has_type' => $assetSpecId > 0,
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
      redirect(url('assets/index'));
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
    if (!$asset) {
      flash('asset_msg', t('msg_asset_not_found'), 'alert alert-danger');
      redirect(url('assets/index'));
      return;
    }
    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    // التحقق من أحقية الوصول لهذا الجهاز ضمن النطاق
    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', t('msg_asset_no_perm_edit'), 'alert alert-danger');
      redirect(url('assets/index'));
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
      verify_csrf(url('assets/index'));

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
        redirect(url('assets/edit', ['id' => $assetId]));
        return;
      }

      if ($canAssignCustody) {
        $assignedTo = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : 0;
      } else {
        $assignedTo = (int)($asset->assigned_to ?? 0);
      }

      // تغيير العهدة من نموذج التعديل يمر ببوابة اعتماد المدير
      // نفسها: بقية التعديلات تُحفظ والعهدة تبقى حتى الاعتماد
      $custodyNotice = '';
      if ($canAssignCustody
          && $assignedTo !== (int)($asset->assigned_to ?? 0)) {
        if ($assignedTo > 0) {
          $targetUser = method_exists($this->userModel, 'getUserById')
            ? $this->userModel->getUserById($assignedTo) : null;
          if (!$targetUser || (int)($targetUser->is_active ?? 1) !== 1) {
            flash('asset_msg', t('msg_invalid_data'), 'alert alert-danger');
            redirect(url('assets/edit', ['id' => $assetId]));
            return;
          }
        }
        $gate = $this->custodyTransferGate($asset, $assignedTo > 0 ? $assignedTo : null);
        if ($gate !== 'direct') {
          $custodyNotice = ' ' . t($gate === 'pending' ? 'custody_msg_pending'
            : ($gate === 'exists' ? 'custody_msg_exists' : 'custody_msg_failed'));
          $assignedTo = (int)($asset->assigned_to ?? 0);
        }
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

        flash('asset_msg', t('msg_asset_updated') . $custodyNotice,
          $custodyNotice !== '' ? 'alert alert-warning' : 'alert alert-success');
        redirect(url('assets/index'));
        return;
      } else {
        die('حدث خطأ أثناء تعديل الجهاز');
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
      'can_delete_asset'   => !function_exists('can') || can('assets.delete'),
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
      redirect(url('assets/index'));
      return;
    }
    verify_csrf(url('assets/index'));

    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) {
      flash('asset_msg', t('msg_asset_invalid_id2'), 'alert alert-danger');
      redirect(url('assets/index'));
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($id) : null;
    if (!$asset) {
      flash('asset_msg', t('msg_asset_not_found'), 'alert alert-danger');
      redirect(url('assets/index'));
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', t('msg_asset_no_perm_delete'), 'alert alert-danger');
      redirect(url('assets/index'));
      return;
    }

    if ($this->assetModel->delete($id)) {
      $tag     = (string)($asset->asset_tag ?? '');
      $type    = (string)($asset->type ?? '');
      $details = "تم حذف جهاز نهائياً | Tag: {$tag} | النوع: {$type}";
      $this->logAssetAction((int)$id, 'delete', $details, $asset);

      flash('asset_msg', t('msg_asset_deleted'));
    } else {
      flash('asset_msg', t('msg_asset_delete_failed'), 'alert alert-danger');
    }

    redirect(url('assets/index'));
  }

  public function my_assets()
  {
    requireCan('assets.view', 'dashboard/index');

    $userId   = (int)($_SESSION['user_id'] ?? 0);
    $myAssets = [];
    if ($userId > 0 && method_exists($this->assetModel, 'getAssetsByUserId')) {
      try {
        // عهدة المستخدم الحالي بس (assigned_to = هو)، بدون نطاق مواقع
        $myAssets = (array)$this->assetModel->getAssetsByUserId($userId);
      } catch (Throwable $e) {
        error_log('[AssetsController::my_assets] ' . $e->getMessage());
        $myAssets = [];
      }
    }
    $data     = ['assets' => $myAssets];
    $this->view('assets/my_assets', $data);
  }

  /* =========================
   * طباعة (قائمة + ملصقات)
   * ========================= */

  /**
   * أجهزة الطباعة/الملصقات: كل المطابقة لفلاتر القائمة
   * (بحث/حالة/نوع/موقع+توابعه/ضمان) وضمن نطاق مواقع المستخدم،
   * أو جهاز واحد بـ id. نفس فلترة index حتى ما تطبع أكثر من المعروض.
   */
  private function assetsForPrint(): array
  {
    $status   = trim((string)($_GET['status'] ?? ''));
    $type     = trim((string)($_GET['type'] ?? ''));
    $warranty = trim((string)($_GET['warranty'] ?? ''));
    $filters = [
      'location_id'      => isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0,
      'q'                => trim((string)($_GET['q'] ?? '')),
      'status'           => $status,
      'type'             => $type,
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

    // طباعة جهاز واحد من صفحته/صفه: id يقيّد النتيجة بهذا الجهاز بس
    $singleId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($singleId > 0) {
      $single = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($singleId) : null;
      return [
        'assets'  => ($single && $this->canAccessAsset($single, $childrenMap)) ? [$single] : [],
        'filters' => $filters,
      ];
    }

    $assets = method_exists($this->assetModel, 'getAssetsFiltered')
      ? (array)$this->assetModel->getAssetsFiltered($filters, $allowedLocationIds)
      : [];

    if ($filters['location_id'] > 0 && is_array($allowedLocationIds) && !in_array((int)$filters['location_id'], $allowedLocationIds, true)) {
      $assets = [];
    }

    // نفس فلترة القائمة الإضافية للحالة والنوع
    if ($status !== '') {
      $assets = array_values(array_filter($assets, fn($a) => ($a->status ?? '') === $status));
    }
    if ($type !== '') {
      $assets = array_values(array_filter($assets, fn($a) => ($a->type ?? '') === $type));
    }
    // فلتر الضمان مثل عرض القائمة (قريب الانتهاء/منتهي)
    if ($warranty === 'soon' || $warranty === 'expired') {
      $today = new DateTime('today');
      $assets = array_values(array_filter($assets, function ($a) use ($warranty, $today) {
        $dateStr = trim((string)($a->warranty_expiry ?? ($a->warranty_expiry_date ?? ($a->warranty_end ?? ''))));
        if ($dateStr === '' || $dateStr === '-') return false;
        try {
          $days = (int)$today->diff(new DateTime($dateStr))->format('%r%a');
        } catch (Throwable $e) {
          return false;
        }
        return $warranty === 'soon' ? ($days >= 0 && $days <= 30) : ($days < 0);
      }));
    }

    return ['assets' => $assets, 'filters' => $filters];
  }

  public function print_list()
  {
    requireCan('assets.view', 'dashboard/index');
    // كشف جماعي بنفس صفوف التصدير: صلاحية التصدير. بطاقة جهاز
    // واحد (?id=) تبقى بصلاحية العرض مثل ورقة البلاغ الواحد.
    if ((int)($_GET['id'] ?? 0) <= 0) {
      requireCan('reports.export', 'assets/index');
    }
    $data = $this->assetsForPrint();
    $data['mode'] = 'list';
    $this->view('assets/print', $data);
  }

  public function print_labels()
  {
    requireCan('assets.view', 'dashboard/index');
    if ((int)($_GET['id'] ?? 0) <= 0) {
      requireCan('reports.export', 'assets/index');
    }
    $data = $this->assetsForPrint();
    $data['mode'] = 'labels';
    $this->view('assets/labels', $data);
  }

  public function generate_tag()
  {
    requireCan('assets.create', 'assets/index');

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['tag' => $this->generateUniqueAssetTag()]);
    exit;
  }

  private function custodyTransferModel()
  {
    try {
      if (!class_exists('CustodyTransfer') && defined('APPROOT')
          && is_file(APPROOT . '/models/CustodyTransfer.php')) {
        require_once APPROOT . '/models/CustodyTransfer.php';
      }
      return class_exists('CustodyTransfer') ? new CustodyTransfer() : null;
    } catch (Throwable $e) {
      return null;
    }
  }

  /**
   * مدير صاحب العهدة الحالي الصالح للاعتماد: نشط ومو محاضر،
   * ومو هو المنفّذ نفسه. صفر = النقل يمشي مباشرة كما كان
   * (لا صاحب عهدة، أو لا مدير، أو المدير هو المنفّذ).
   */
  private function custodyApprovalManagerId(int $fromUserId, int $actorId): int
  {
    if ($fromUserId <= 0) {
      return 0;
    }
    try {
      $holder = method_exists($this->userModel, 'getUserById')
        ? $this->userModel->getUserById($fromUserId) : null;
      $managerId = (int)($holder->manager_id ?? 0);
      if ($managerId <= 0 || $managerId === $actorId || $managerId === $fromUserId) {
        return 0;
      }
      $manager = $this->userModel->getUserById($managerId);
      if (!$manager || (int)($manager->is_active ?? 0) !== 1
          || mb_strtolower(trim((string)($manager->role ?? ''))) === 'lecturer') {
        return 0;
      }
      return $managerId;
    } catch (Throwable $e) {
      return 0;
    }
  }

  /**
   * بوابة نقل العهدة: إذا الجهاز بعهدة موظف له مدير مباشر صالح
   * غير المنفّذ، يُنشأ طلب اعتماد ولا يتغيّر صاحب العهدة الآن.
   * ترجع: 'direct' يمشي النقل | 'pending' أُنشئ طلب |
   * 'exists' فيه طلب معلّق أصلاً | 'failed' تعذّر إنشاء الطلب.
   */
  private function custodyTransferGate($asset, ?int $toUserId): string
  {
    $fromUserId = (int)($asset->assigned_to ?? 0);
    $targetId = $toUserId !== null && $toUserId > 0 ? $toUserId : 0;
    if ($fromUserId <= 0 || $fromUserId === $targetId) {
      return 'direct';
    }
    $actorId = (int)($_SESSION['user_id'] ?? 0);
    $managerId = $this->custodyApprovalManagerId($fromUserId, $actorId);
    if ($managerId <= 0) {
      return 'direct';
    }
    $model = $this->custodyTransferModel();
    if (!$model) {
      return 'failed';
    }
    if ($model->pendingForAsset((int)$asset->id)) {
      return 'exists';
    }
    $requestId = $model->createPending(
      (int)$asset->id, $fromUserId, $targetId > 0 ? $targetId : null,
      $managerId, $actorId);
    if ($requestId <= 0) {
      return $model->pendingForAsset((int)$asset->id) ? 'exists' : 'failed';
    }
    $toName = $targetId > 0 ? $this->getUserDisplayName($targetId) : 'إخلاء العهدة';
    $this->logAssetAction((int)$asset->id, 'transfer',
      'طُلب اعتماد نقل العهدة من ' . $this->getUserDisplayName($fromUserId)
      . ' إلى ' . $toName . ' من المدير المباشر '
      . $this->getUserDisplayName($managerId), $asset);
    return 'pending';
  }

  /** قرار المدير المباشر على طلب نقل عهدة (قبول ينفّذ، رفض بسبب). */
  public function custody_decide()
  {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('dashboard/my-day'));
      return;
    }
    if (function_exists('verify_csrf')) {
      verify_csrf(url('dashboard/my-day'));
    }
    $requestId = (int)($_POST['request_id'] ?? 0);
    $approve = (string)($_POST['decision'] ?? '') === 'approve';
    $reason = trim((string)($_POST['reason'] ?? ''));
    $me = (int)($_SESSION['user_id'] ?? 0);
    $model = $this->custodyTransferModel();
    $request = $model && $requestId > 0 ? $model->getById($requestId) : null;
    if (!$request || (string)$request->status !== 'pending') {
      flash('asset_msg', t('custody_msg_not_pending'), 'alert alert-danger');
      redirect(url('dashboard/my-day'));
      return;
    }
    $isSuper = function_exists('isSuperAdmin') && isSuperAdmin();
    // لو تغيّر مدير صاحب العهدة بعد الطلب ينتقل القرار للمدير الجديد
    $currentManagerId = $this->custodyApprovalManagerId(
      (int)$request->from_user_id, (int)($request->requested_by ?? 0));
    if ($currentManagerId > 0 && $currentManagerId !== (int)$request->manager_id) {
      $model->reassignManager($requestId, $currentManagerId);
      $request->manager_id = $currentManagerId;
    }
    if (!$isSuper && (int)$request->manager_id !== $me) {
      flash('asset_msg', t('custody_msg_not_yours'), 'alert alert-danger');
      redirect(url('dashboard/my-day'));
      return;
    }
    if (!$approve && $reason === '') {
      flash('asset_msg', t('custody_msg_reason_required'), 'alert alert-danger');
      redirect(url('dashboard/my-day'));
      return;
    }
    $result = $model->decide($requestId, $approve, $reason, $me);
    if ($result === 'approved') {
      $toId = (int)($request->to_user_id ?? 0);
      $this->logAssetAction((int)$request->asset_id, 'transfer',
        'اعتمد المدير المباشر نقل العهدة من '
        . $this->getUserDisplayName((int)$request->from_user_id) . ' إلى '
        . ($toId > 0 ? $this->getUserDisplayName($toId) : 'إخلاء العهدة'));
      flash('asset_msg', t('custody_msg_approved'));
    } elseif ($result === 'rejected') {
      $this->logAssetAction((int)$request->asset_id, 'transfer',
        'رفض المدير المباشر نقل العهدة: ' . $reason);
      flash('asset_msg', t('custody_msg_rejected'));
    } else {
      flash('asset_msg', t('custody_msg_stale'), 'alert alert-danger');
    }
    redirect(url('dashboard/my-day'));
  }

  /** إلغاء طلب نقل معلّق من طالبه أو المشرف العام. */
  public function custody_cancel()
  {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('dashboard/my-day'));
      return;
    }
    if (function_exists('verify_csrf')) {
      verify_csrf(url('dashboard/my-day'));
    }
    $requestId = (int)($_POST['request_id'] ?? 0);
    $me = (int)($_SESSION['user_id'] ?? 0);
    $model = $this->custodyTransferModel();
    $request = $model && $requestId > 0 ? $model->getById($requestId) : null;
    $isSuper = function_exists('isSuperAdmin') && isSuperAdmin();
    if ($request && (string)$request->status === 'pending'
        && ($isSuper || (int)($request->requested_by ?? 0) === $me)) {
      $model->markCancelled($requestId, $me);
      flash('asset_msg', t('custody_msg_cancelled'));
    } else {
      flash('asset_msg', t('custody_msg_not_pending'), 'alert alert-danger');
    }
    redirect(url('dashboard/my-day'));
  }

  public function assign()
  {
    requireCan('assets.assign', 'assets/index');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('assets/index'));
      return;
    }

    if (function_exists('verify_csrf')) {
      verify_csrf(url('assets/index'));
    }

    $assetId = (int)($_POST['asset_id'] ?? 0);
    $userId  = (int)($_POST['user_id'] ?? 0);

    if ($assetId <= 0 || $userId <= 0) {
      flash('asset_msg', t('msg_invalid_data'), 'alert alert-danger');
      redirect(url('assets/show', ['id' => $assetId]));
      return;
    }

    $asset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
    if (!$asset) {
      flash('asset_msg', t('msg_asset_not_found'), 'alert alert-danger');
      redirect(url('assets/index'));
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    // لا تُنقل العهدة إلى حساب معطّل أو غير موجود
    $targetUser = method_exists($this->userModel, 'getUserById') ? $this->userModel->getUserById($userId) : null;
    if (!$targetUser || (int)($targetUser->is_active ?? 1) !== 1) {
      flash('asset_msg', t('msg_invalid_data'), 'alert alert-danger');
      redirect(url('assets/show', ['id' => $assetId]));
      return;
    }

    if (!$this->canAccessAsset($asset, $childrenMap)) {
      flash('asset_msg', t('msg_asset_no_perm_assign'), 'alert alert-danger');
      redirect(url('assets/index'));
      return;
    }

    // نقل من صاحب عهدة له مدير مباشر: اعتماد المدير أولاً
    $gate = $this->custodyTransferGate($asset, $userId);
    if ($gate !== 'direct') {
      flash('asset_msg', t($gate === 'pending' ? 'custody_msg_pending'
        : ($gate === 'exists' ? 'custody_msg_exists' : 'custody_msg_failed')),
        $gate === 'failed' ? 'alert alert-danger' : 'alert alert-warning');
      redirect(url('assets/show', ['id' => $assetId]));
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
      $details = "تم تسليم الجهاز إلى الموظف: {$empName} | AssetID={$assetId} | UserID={$userId}";
      $this->logAssetAction($assetId, 'assign', $details);

      flash('asset_msg', t('msg_asset_assigned'));
    } else {
      flash('asset_msg', t('msg_asset_assign_failed'), 'alert alert-danger');
    }

    redirect(url('assets/show', ['id' => $assetId]));
  }

  public function unassign()
  {
    requireCan('assets.assign', 'assets/index');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('assets/index'));
      return;
    }

    if (function_exists('verify_csrf')) {
      verify_csrf(url('assets/index'));
    }

    $assetId = (int)($_POST['asset_id'] ?? 0);
    if ($assetId <= 0) {
      redirect(url('assets/index'));
      return;
    }

    $oldAsset = method_exists($this->assetModel, 'getAssetById') ? $this->assetModel->getAssetById($assetId) : null;
    if (!$oldAsset) {
      flash('asset_msg', t('msg_asset_not_found'), 'alert alert-danger');
      redirect(url('assets/index'));
      return;
    }

    $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
    [$childrenMap, $parentMap] = $this->buildLocationMaps($locationsAll);

    if (!$this->canAccessAsset($oldAsset, $childrenMap)) {
      flash('asset_msg', t('msg_asset_no_perm_unassign'), 'alert alert-danger');
      redirect(url('assets/index'));
      return;
    }

    // إخلاء عهدة موظف له مدير مباشر يمر باعتماده، حتى لا يكون
    // الإخلاء ثم التسليم التفافاً على اعتماد النقل
    $gate = $this->custodyTransferGate($oldAsset, null);
    if ($gate !== 'direct') {
      flash('asset_msg', t($gate === 'pending' ? 'custody_msg_pending'
        : ($gate === 'exists' ? 'custody_msg_exists' : 'custody_msg_failed')),
        $gate === 'failed' ? 'alert alert-danger' : 'alert alert-warning');
      redirect(url('assets/show', ['id' => $assetId]));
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
      $details = "تم إخلاء العهدة وإلغاء تسليم الجهاز{$prevUser}";
      $this->logAssetAction($assetId, 'unassign', $details, $oldAsset);

      flash('asset_msg', t('msg_asset_unassigned'));
    } else {
      flash('asset_msg', t('msg_asset_unassign_failed'), 'alert alert-danger');
    }

    redirect(url('assets/show', ['id' => $assetId]));
  }

  /** تصدير الأصول Excel — نفس مسار exportCsv الذي صار XLSX حقيقياً */
  public function exportXlsx()
  {
    $this->exportCsv();
  }


  /* ==========================
   * كتالوج المواصفات (Device Specs Catalog)
   * ========================== */


  /** مفاتيح باراميترات فلاتر الكتالوج في الرابط (للطباعة والقوالب المحفوظة) */
  private const CATALOG_PARAM_KEYS = [
    'cq', 'cram', 'cos', 'ccpu', 'cgpu', 'cstorage', 'ccampus', 'cusage', 'ctier', 'csort', 'calert',
  ];

  /** تنظيف باراميترات فلاتر الكتالوج من أي مصدر (GET/POST/قالب محفوظ) */
  private function sanitizeCatalogParams(array $src): array
  {
    $params = [];
    foreach (self::CATALOG_PARAM_KEYS as $k) {
      $v = isset($src[$k]) && is_scalar($src[$k]) ? trim((string)$src[$k]) : '';
      if ($v !== '') $params[$k] = mb_substr($v, 0, 190);
    }
    if (isset($params['cusage']) && !in_array($params['cusage'], ['labs', 'assets', 'classrooms', 'places', 'unused'], true)) {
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
    if (isset($params['calert']) && !in_array($params['calert'], ['concentration', 'noloc', 'override', 'unused'], true)) {
      unset($params['calert']);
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
      'alert'   => $p['calert'] ?? '',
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
      redirect(url('assets/index', ['view' => 'catalog']));
      return;
    }
    verify_csrf(url('assets/index', ['view' => 'catalog']));

    $params = $this->sanitizeCatalogParams($_POST);
    $back = url('assets/index', array_merge(['view' => 'catalog'], $params));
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
      if (($f['alert'] ?? '') !== ''
          && !in_array($f['alert'], (array)($sp->dist_alert_kinds ?? []), true)) return false;
      $usage = $f['usage'] ?? '';
      if ($usage === 'labs' && (int)($sp->devices_count ?? 0) <= 0) return false;
      if ($usage === 'assets' && (int)($sp->assets_count ?? 0) <= 0) return false;
      if ($usage === 'classrooms' && (int)($sp->classroom_devices ?? 0) <= 0) return false;
      if ($usage === 'places' && (int)($sp->place_devices ?? 0) <= 0) return false;
      if ($usage === 'unused' && ((int)($sp->devices_count ?? 0) > 0
          || (int)($sp->assets_count ?? 0) > 0
          || (int)($sp->classroom_devices ?? 0) > 0
          || (int)($sp->place_devices ?? 0) > 0)) return false;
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
          + (int)($sp->classroom_devices ?? 0) + (int)($sp->place_devices ?? 0),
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

  /* ==========================
   * خريطة توزيع أنواع الأجهزة (Distribution Map)
   * ========================== */

  /** نطاق الدور الخام: mode (all|locations|own) + جذور المواقع — مثل القاعات */
  private function distributionRoleScope(): array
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

  private function classroomModelSafe()
  {
    try {
      if (!class_exists('Classroom') && defined('APPROOT')
          && is_file(APPROOT . '/models/Classroom.php')) {
        require_once APPROOT . '/models/Classroom.php';
      }
      return class_exists('Classroom') ? new Classroom() : null;
    } catch (Throwable $e) {
      return null;
    }
  }

  /**
   * نطاق عرض تفاصيل التوزيع:
   * - الأصول: نفس قائمة الأصول (كل المواقع | مواقع محددة وفروعها + عهدتي | عهدتي فقط).
   * - القاعات: نفس صفحة القاعات (التقييد فقط عند اختيار مواقع محددة،
   *   ويشمل قاعات مبنى مصرح به؛ وضع «عهدتي فقط» لا يخفي القاعات).
   * - المعامل: نفس نطاق صفحة المعامل (مواقع محددة صراحة بس).
   * الإجماليات نفسها عالمية دائماً لتطابق عدّادات «أين يُستخدم؟»،
   * وما حُجب من التفاصيل يظهر رقماً واحداً «خارج نطاقك» للمطابقة.
   */
  private function distributionScope(): array
  {
    $locationsAll = [];
    try {
      $locationsAll = method_exists($this->locationModel, 'getAll')
        ? ($this->locationModel->getAll() ?: []) : [];
    } catch (Throwable $e) {
      $locationsAll = [];
    }
    [$childrenMap] = $this->buildLocationMaps($locationsAll);

    $assetLocs = $this->getAllowedLocationIdsForAssets();
    if (is_array($assetLocs) && $assetLocs !== []) {
      $assetLocs = $this->expandIdsWithDescendants($assetLocs, $childrenMap);
    }

    $roomModel = $this->classroomModelSafe();
    $roomLocs = null;
    $scope = $this->distributionRoleScope();
    if (($scope['mode'] ?? 'all') === 'locations') {
      $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
      if ($allowed === null) {
        $roomLocs = null;
      } elseif ($allowed === []) {
        $roomLocs = [];
      } else {
        $extra = ($roomModel && method_exists($roomModel, 'classroomLocationIdsForBuildingScope'))
          ? $roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? [])
          : [];
        $roomLocs = array_values(array_unique(array_merge(array_map('intval', $allowed), $extra)));
      }
    }

    $labLocs = null;
    try {
      if (!class_exists('Lab') && defined('APPROOT') && is_file(APPROOT . '/models/Lab.php')) {
        require_once APPROOT . '/models/Lab.php';
      }
      if (class_exists('Lab')) {
        $labLocs = (new Lab())->allowedLocationIdsForCurrentUser();
      }
    } catch (Throwable $e) {
      $labLocs = [];
    }

    return [
      // تفاصيل كل قسم بصلاحية قسمه، مو بصلاحية أنواع الأجهزة بس
      'can_labs' => !function_exists('can') || can('labs.view'),
      'lab_locs' => $labLocs,
      'lab_loc_set' => is_array($labLocs) ? array_flip(array_map('intval', $labLocs)) : null,
      'can_classrooms' => !function_exists('can') || can('classrooms.view'),
      'can_places' => !function_exists('can') || can('warehouses_offices.view'),
      'can_assets' => !function_exists('can') || can('assets.view'),
      'asset_locs' => $assetLocs,
      'asset_loc_set' => is_array($assetLocs) ? array_flip(array_map('intval', $assetLocs)) : null,
      'room_locs' => $roomLocs,
      'room_loc_set' => is_array($roomLocs) ? array_flip(array_map('intval', $roomLocs)) : null,
      'room_model' => $roomModel,
      'uid' => (int)($_SESSION['user_id'] ?? 0),
    ];
  }

  private function distributionAssetVisible($row, array $scope): bool
  {
    if ($scope['asset_locs'] === null) {
      return true;
    }
    $uid = (int)$scope['uid'];
    if ($uid > 0 && (int)($row->assigned_to ?? 0) === $uid) {
      return true;
    }
    $locId = (int)($row->location_id ?? 0);
    return $locId > 0 && isset($scope['asset_loc_set'][$locId]);
  }

  private function distributionRoomVisible($row, array $scope): bool
  {
    if ($scope['room_locs'] === null) {
      return true;
    }
    if ($scope['room_locs'] === []) {
      return false;
    }
    $locId = (int)($row->location_id ?? 0);
    if ($locId > 0 && isset($scope['room_loc_set'][$locId])) {
      return true;
    }
    $roomModel = $scope['room_model'];
    $campus = trim((string)($row->campus ?? ''));
    if ($roomModel && $campus !== '' && method_exists($roomModel, 'campusLocationId')) {
      $campusLocId = $roomModel->campusLocationId($campus);
      if ($campusLocId !== null && isset($scope['room_loc_set'][(int)$campusLocId])) {
        return true;
      }
      // قاعة غير مزامنة بعد بلا مبنى داخل مقر فيه موقع مصرح: مثل صفحة القاعات
      if ($locId <= 0 && trim((string)($row->building ?? '')) === ''
          && method_exists($roomModel, 'campusHasAllowedLocation')
          && $roomModel->campusHasAllowedLocation($campus, $scope['room_locs'])) {
        return true;
      }
    }
    return false;
  }

  /** اسم مقر الأصل: جذر شجرة موقعه (المقر أعلى الشجرة عادةً) */
  private function distributionCampusOfLocation(int $locId, array $locById): string
  {
    if ($locId <= 0 || !isset($locById[$locId])) {
      return '';
    }
    $cur = $locById[$locId];
    $guard = 0;
    while ((int)($cur->parent_id ?? 0) > 0 && isset($locById[(int)$cur->parent_id]) && $guard++ < 30) {
      $cur = $locById[(int)$cur->parent_id];
    }
    return trim((string)($cur->name_ar ?? ''));
  }

  /**
   * هل موقع الأصل هو هذا المعمل بالضبط؟ مطابقة اسم كاملة،
   * أو اسم المعمل جزء كامل من موقع مركّب مثل «مبنى 1 - معمل 1».
   * «معمل 1» ما يطابق «معمل 10» أبداً.
   */
  private function distributionLocationMatchesPlace(string $location, string $placeName): bool
  {
    $norm = function (string $v): string {
      $v = mb_strtolower(trim($v));
      return preg_replace('/\s+/u', ' ', $v) ?? $v;
    };
    $segments = function (string $v) use ($norm): array {
      $parts = preg_split('/[-\x{2013}\x{2014}\/|,\x{060C}:;()]+/u', $v) ?: [];
      $out = [];
      foreach ($parts as $part) {
        $part = $norm($part);
        if ($part !== '') $out[] = $part;
      }
      return $out;
    };
    $locNorm = $norm($location);
    $placeNorm = $norm($placeName);
    if ($locNorm === '' || $placeNorm === '') return false;
    if ($locNorm === $placeNorm) return true;
    $locParts = $segments($location);
    $placeParts = $segments($placeName);
    if ($placeParts === [] || count($placeParts) > count($locParts)) return false;
    // اسم المعمل كاملاً كأجزاء متتالية داخل الموقع المركّب
    for ($i = 0; $i + count($placeParts) <= count($locParts); $i++) {
      if (array_slice($locParts, $i, count($placeParts)) === $placeParts) return true;
    }
    return false;
  }

  /** إرفاق أنواع تنبيهات التوزيع بكل نوع (لفلتر calert) وإرجاع التجميع */
  private function attachDistributionAlerts(array $specs): array
  {
    $built = $this->buildDistribution($specs);
    foreach ($specs as $spRow) {
      $spRow->dist_alert_kinds = $built['by_spec'][(int)($spRow->id ?? 0)]['alert_kinds'] ?? [];
    }
    return $built;
  }

  /**
   * تجميع خريطة التوزيع لأنواع معطاة من صفوف spec_id الخام:
   * إجماليات مطابقة لعدّادات الاستخدام، جدول مقرات، شجرة تفاصيل
   * مقيدة بالنطاق، وتنبيهات عدم التوازن.
   *
   * @return array{by_spec:array<int,array>,overview:array}
   */
  private function buildDistribution(array $specs, ?int $onlySpecId = null): array
  {
    $model = $this->deviceSpecModel();
    $rows = ['labs' => [], 'classrooms' => [], 'assets' => [], 'locations' => []];
    if ($model && method_exists($model, 'distributionRows')) {
      try {
        $rows = array_merge($rows, (array)$model->distributionRows($onlySpecId));
      } catch (Throwable $e) {
        error_log('[AssetsController::buildDistribution] ' . $e->getMessage());
      }
    }
    $scope = $this->distributionScope();
    $locById = [];
    foreach ((array)$rows['locations'] as $loc) {
      $locById[(int)($loc->id ?? 0)] = $loc;
    }

    $bySpec = [];
    foreach ($specs as $sp) {
      $sid = (int)($sp->id ?? 0);
      if ($sid <= 0) continue;
      $labsDevices = max(0, (int)($sp->devices_count ?? 0));
      $roomDevices = max(0, (int)($sp->classroom_devices ?? 0));
      $placeDevices = max(0, (int)($sp->place_devices ?? 0));
      $assetsCount = max(0, (int)($sp->assets_count ?? 0));
      $bySpec[$sid] = [
        'spec' => $sp,
        'totals' => [
          'labs' => $labsDevices,
          'classrooms' => $roomDevices,
          'places' => $placeDevices,
          'assets' => $assetsCount,
          'total' => $labsDevices + $roomDevices + $placeDevices + $assetsCount,
          'labs_places' => max(0, (int)($sp->labs_count ?? 0)),
          'rooms_places' => max(0, (int)($sp->classrooms_count ?? 0)),
          'places_places' => max(0, (int)($sp->places_count ?? 0)),
          'groups' => max(0, (int)($sp->groups_count ?? 0)),
        ],
        'campuses' => [],
        'visible' => ['labs' => 0, 'classrooms' => 0, 'places' => 0, 'assets' => 0, 'total' => 0],
        'alerts' => [],
        'alert_kinds' => [],
        'override_assets' => [],
        'override_count' => 0,
        'serial_rows' => [],
        'duplicate_deduct' => 0,
        'duplicates' => [],
        'no_location' => 0,
        'top_campus' => null,
      ];
    }

    $campusEntry = function (array &$dist, string $campus): string {
      $key = mb_strtolower(trim($campus));
      if (!isset($dist['campuses'][$key])) {
        $dist['campuses'][$key] = [
          'key' => $key, 'name' => trim($campus),
          'labs' => 0, 'classrooms' => 0, 'places' => 0, 'assets' => 0, 'total' => 0,
          'labs_places' => [], 'rooms_places' => [], 'places_places' => [], 'assets_places' => 0,
          'lab_place_ids' => [], 'room_place_ids' => [], 'place_place_ids' => [],
          'lab_rows' => [], 'room_rows' => [], 'asset_rows' => [],
        ];
      }
      return $key;
    };

    // المعامل: التفاصيل بصلاحية labs.view وداخل نطاق مواقع المعامل
    foreach ((array)$rows['labs'] as $r) {
      $sid = (int)($r->spec_id ?? 0);
      if (!isset($bySpec[$sid])) continue;
      $devices = (int)($r->devices ?? 0);
      $campus = trim((string)($r->campus ?? ''));
      if ($campus === '') {
        $campus = $this->distributionCampusOfLocation((int)($r->location_id ?? 0), $locById);
      }
      $key = $campusEntry($bySpec[$sid], $campus);
      $bySpec[$sid]['campuses'][$key]['labs'] += $devices;
      $bySpec[$sid]['campuses'][$key]['total'] += $devices;
      $bySpec[$sid]['campuses'][$key]['labs_places'][(int)($r->lab_id ?? 0)] = true;
      $bySpec[$sid]['campuses'][$key]['lab_place_ids'][(int)($r->lab_id ?? 0)] = true;
      $labVisible = !empty($scope['can_labs'])
        && (($scope['lab_locs'] ?? null) === null
            || isset($scope['lab_loc_set'][(int)($r->location_id ?? 0)]));
      if ($labVisible) {
        $bySpec[$sid]['campuses'][$key]['lab_rows'][] = [
          'id' => (int)($r->lab_id ?? 0),
          'name' => (string)($r->lab_name ?? ''),
          'devices' => $devices,
          'groups' => (int)($r->groups_count ?? 0),
        ];
        $bySpec[$sid]['visible']['labs'] += $devices;
      }
      if ($campus === '') $bySpec[$sid]['no_location'] += max(0, $devices);
    }

    // القاعات: عناصر صفاً صفاً، والتفاصيل مقيدة بنطاق القاعات
    foreach ((array)$rows['classrooms'] as $r) {
      $sid = (int)($r->spec_id ?? 0);
      if (!isset($bySpec[$sid])) continue;
      $qty = max(0, (int)($r->quantity ?? 0));
      $campus = trim((string)($r->campus ?? ''));
      if ($campus === '') {
        $campus = $this->distributionCampusOfLocation((int)($r->location_id ?? 0), $locById);
      }
      $key = $campusEntry($bySpec[$sid], $campus);
      $isPlace = in_array((string)($r->place_type ?? 'classroom'), ['warehouse', 'office'], true);
      $bucket = $isPlace ? 'places' : 'classrooms';
      $bySpec[$sid]['campuses'][$key][$bucket] += $qty;
      $bySpec[$sid]['campuses'][$key]['total'] += $qty;
      $roomId = (int)($r->classroom_id ?? 0);
      if ($isPlace) {
        $bySpec[$sid]['campuses'][$key]['places_places'][$roomId] = true;
        $bySpec[$sid]['campuses'][$key]['place_place_ids'][$roomId] = true;
      } else {
        $bySpec[$sid]['campuses'][$key]['rooms_places'][$roomId] = true;
        $bySpec[$sid]['campuses'][$key]['room_place_ids'][$roomId] = true;
      }
      if ($campus === '') $bySpec[$sid]['no_location'] += $qty;
      $roomVisible = !empty($scope[$isPlace ? 'can_places' : 'can_classrooms'])
        && $this->distributionRoomVisible($r, $scope);
      // صف السيريال يدخل حساب التكرار دائماً (حتى لو التفاصيل خارج
      // صلاحية المستخدم) حتى ما يتغير الخصم حسب المستخدم. الكمية
      // صفر ما تمثل جهازاً فما تدخل ولا تخفي جهازاً حقيقياً.
      if ($qty > 0) {
        $bySpec[$sid]['serial_rows'][] = [
          'kind' => $isPlace ? 'place' : 'classroom', 'campus_key' => $key, 'campus' => $campus, 'place_id' => $roomId,
          'spec_id' => $sid, 'serial' => trim((string)($r->serial ?? '')),
          'label' => (string)($r->room_name ?? ''), 'visible' => $roomVisible,
          'asset_id' => 0, 'item_id' => (int)($r->item_id ?? 0), 'quantity' => $qty,
        ];
      }
      if (!$roomVisible) continue;
      $bySpec[$sid]['visible'][$bucket] += $qty;
      if (!isset($bySpec[$sid]['campuses'][$key]['room_rows'][$roomId])) {
        $bySpec[$sid]['campuses'][$key]['room_rows'][$roomId] = [
          'id' => $roomId,
          'place_type' => (string)($r->place_type ?? 'classroom'),
          'name' => (string)($r->room_name ?? ''),
          'building' => trim((string)($r->building ?? '')),
          'devices' => 0,
          'items' => [],
        ];
      }
      $bySpec[$sid]['campuses'][$key]['room_rows'][$roomId]['devices'] += $qty;
      $bySpec[$sid]['campuses'][$key]['room_rows'][$roomId]['items'][] = [
        'item_id' => (int)($r->item_id ?? 0),
        'item_type' => (string)($r->item_type ?? ''),
        'brand_model' => (string)($r->brand_model ?? ''),
        'serial' => (string)($r->serial ?? ''),
        'status' => (string)($r->status ?? ''),
        'quantity' => $qty,
      ];
    }

    // الأصول الفردية: المقر من جذر الموقع، والتفاصيل مقيدة بنطاق الأصول
    foreach ((array)$rows['assets'] as $r) {
      $sid = (int)($r->spec_id ?? 0);
      if (!isset($bySpec[$sid])) continue;
      $sp = $bySpec[$sid]['spec'];
      $locId = (int)($r->location_id ?? 0);
      $campus = $this->distributionCampusOfLocation($locId, $locById);
      $key = $campusEntry($bySpec[$sid], $campus);
      $bySpec[$sid]['campuses'][$key]['assets']++;
      $bySpec[$sid]['campuses'][$key]['total']++;
      $bySpec[$sid]['campuses'][$key]['assets_places']++;
      if ($locId <= 0) $bySpec[$sid]['no_location']++;

      // تجاوز مواصفة فردي مختلف عن مواصفة النوع
      $diffs = [];
      foreach (['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $f) {
        $own = trim((string)($r->$f ?? ''));
        if ($own === '') continue;
        $ownNorm = class_exists('DeviceSpec') ? DeviceSpec::normalizeField($f, $own) : $own;
        $typeNorm = class_exists('DeviceSpec')
          ? DeviceSpec::normalizeField($f, (string)($sp->$f ?? ''))
          : trim((string)($sp->$f ?? ''));
        if (mb_strtolower($ownNorm) !== mb_strtolower($typeNorm)) {
          $diffs[] = ['field' => $f, 'own' => $ownNorm, 'type' => $typeNorm];
        }
      }
      $visible = !empty($scope['can_assets']) && $this->distributionAssetVisible($r, $scope);
      if ($diffs !== []) {
        $bySpec[$sid]['override_count']++;
        if ($visible) {
          $bySpec[$sid]['override_assets'][] = [
            'id' => (int)($r->id ?? 0),
            'tag' => (string)($r->asset_tag ?? ''),
            'serial' => (string)($r->serial_no ?? ''),
            'diffs' => $diffs,
          ];
        }
      }
      $bySpec[$sid]['serial_rows'][] = [
        'kind' => 'asset', 'campus_key' => $key, 'campus' => $campus, 'place_id' => 0,
        'spec_id' => $sid, 'serial' => trim((string)($r->serial_no ?? '')),
        'label' => (string)(($r->asset_tag ?? '') !== '' ? $r->asset_tag : ('#' . (int)($r->id ?? 0))),
        'visible' => $visible, 'asset_id' => (int)($r->id ?? 0),
        'item_id' => 0, 'quantity' => 1,
      ];
      if (!$visible) continue;
      $bySpec[$sid]['visible']['assets']++;
      $bySpec[$sid]['campuses'][$key]['asset_rows'][] = [
        'id' => (int)($r->id ?? 0),
        'tag' => (string)($r->asset_tag ?? ''),
        'serial' => (string)($r->serial_no ?? ''),
        'status' => (string)($r->status ?? ''),
        'location' => (string)($r->location_name ?? ''),
        'assigned' => (string)($r->assigned_name ?? ''),
        'has_override' => $diffs !== [],
        'is_duplicate_deducted' => false,
      ];
    }

    // خصم التكرار المؤكد من تفاصيل المقرات والأماكن حتى تطابق
    // الإجماليات الصافية بعدّادات الكتالوج (getAll خصمها أصلاً).
    // المكرر: نفس الرقم التسلسلي الحقيقي ونفس النوع، ينحسب مرة وحدة.
    foreach ($bySpec as $sid => &$distDedup) {
      $dedup = class_exists('DeviceSpec')
        ? DeviceSpec::duplicateExtras($distDedup['serial_rows'])
        : ['extras' => [], 'duplicates' => []];
      $distDedup['duplicate_deduct'] = count($dedup['extras']);
      $distDedup['duplicates'] = $dedup['duplicates'];
      foreach ($dedup['extras'] as $extra) {
        $key = (string)($extra['campus_key'] ?? '');
        if (!isset($distDedup['campuses'][$key])) continue;
        $kind = $extra['kind'] === 'classroom' ? 'classrooms'
          : ($extra['kind'] === 'place' ? 'places' : 'assets');
        $distDedup['campuses'][$key][$kind] =
          max(0, (int)$distDedup['campuses'][$key][$kind] - 1);
        $distDedup['campuses'][$key]['total'] =
          max(0, (int)$distDedup['campuses'][$key]['total'] - 1);
        if (!empty($extra['visible'])) {
          $distDedup['visible'][$kind] = max(0, (int)$distDedup['visible'][$kind] - 1);
        }
        if (in_array($extra['kind'], ['classroom', 'place'], true)) {
          $roomId = (int)($extra['place_id'] ?? 0);
          if (isset($distDedup['campuses'][$key]['room_rows'][$roomId])) {
            $distDedup['campuses'][$key]['room_rows'][$roomId]['devices'] =
              max(0, (int)$distDedup['campuses'][$key]['room_rows'][$roomId]['devices'] - 1);
            foreach ($distDedup['campuses'][$key]['room_rows'][$roomId]['items'] as &$itemRow) {
              if ((int)($itemRow['item_id'] ?? 0) === (int)($extra['item_id'] ?? 0)) {
                $itemRow['duplicate_deduct'] = (int)($itemRow['duplicate_deduct'] ?? 0) + 1;
              }
            }
            unset($itemRow);
          }
        } else {
          foreach ($distDedup['campuses'][$key]['asset_rows'] as &$assetRow) {
            if ((int)($assetRow['id'] ?? 0) === (int)($extra['asset_id'] ?? 0)) {
              $assetRow['is_duplicate_deducted'] = true;
            }
          }
          unset($assetRow);
        }
      }
    }
    unset($distDedup);

    $overview = [
      'types' => count($bySpec), 'total' => 0,
      'labs' => 0, 'classrooms' => 0, 'places' => 0, 'assets' => 0,
      'labs_places' => [], 'rooms_places' => [], 'places_places' => [],
      'campuses' => [],
      'alert_counts' => ['concentration' => 0, 'noloc' => 0, 'override' => 0, 'unused' => 0],
      'duplicate_deduct' => 0,
    ];

    foreach ($bySpec as $sid => &$dist) {
      $total = (int)$dist['totals']['total'];
      // ترتيب المقرات: الأكبر أولاً و«بدون مقر» أخيراً دائماً
      $campuses = array_values($dist['campuses']);
      foreach ($campuses as &$c) {
        $c['labs_places'] = count($c['labs_places']);
        $c['rooms_places'] = count($c['rooms_places']);
        $c['places_places'] = count($c['places_places'] ?? []);
        $c['room_rows'] = array_values($c['room_rows']);
        $c['share'] = $total > 0 ? (int)round($c['total'] * 100 / $total) : 0;
      }
      unset($c);
      usort($campuses, function ($a, $b) {
        $aEmpty = ($a['name'] === '') ? 1 : 0;
        $bEmpty = ($b['name'] === '') ? 1 : 0;
        return ($aEmpty <=> $bEmpty) ?: (($b['total'] <=> $a['total'])
          ?: strnatcasecmp($a['name'], $b['name']));
      });
      $dist['campuses'] = $campuses;

      $dist['visible']['total'] = $dist['visible']['labs']
        + $dist['visible']['classrooms'] + ($dist['visible']['places'] ?? 0)
        + $dist['visible']['assets'];
      $dist['hidden'] = [
        'labs' => max(0, $dist['totals']['labs'] - $dist['visible']['labs']),
        'classrooms' => max(0, $dist['totals']['classrooms'] - $dist['visible']['classrooms']),
        'places' => max(0, ($dist['totals']['places'] ?? 0) - ($dist['visible']['places'] ?? 0)),
        'assets' => max(0, $dist['totals']['assets'] - $dist['visible']['assets']),
      ];
      $dist['hidden']['total'] = $dist['hidden']['labs']
        + $dist['hidden']['classrooms'] + $dist['hidden']['places']
        + $dist['hidden']['assets'];

      // أعلى مقر (غير فارغ) لتنبيه التركز
      foreach ($campuses as $c) {
        if ($c['name'] !== '') {
          $dist['top_campus'] = [
            'name' => $c['name'], 'total' => (int)$c['total'],
            'share' => $total > 0 ? (int)round($c['total'] * 100 / $total) : 0,
          ];
          break;
        }
      }

      // تنبيهات عدم التوازن
      if ($total === 0) {
        $dist['alerts'][] = ['kind' => 'unused', 'count' => 0];
      }
      // تركز 75%+ بمقر واحد — من 4 أجهزة فأكثر حتى لا يزعج نوع بجهاز أو جهازين
      if ($total >= 4 && $dist['top_campus'] !== null
          && $dist['top_campus']['total'] * 100 >= 75 * $total) {
        $dist['alerts'][] = [
          'kind' => 'concentration',
          'count' => (int)$dist['top_campus']['total'],
          'campus' => (string)$dist['top_campus']['name'],
          'share' => (int)$dist['top_campus']['share'],
        ];
      }
      if ($dist['no_location'] > 0) {
        $dist['alerts'][] = ['kind' => 'noloc', 'count' => (int)$dist['no_location']];
      }
      if ($dist['override_count'] > 0) {
        $dist['alerts'][] = ['kind' => 'override', 'count' => (int)$dist['override_count']];
      }
      $dist['alert_kinds'] = array_map(fn($a) => $a['kind'], $dist['alerts']);
      foreach ($dist['alert_kinds'] as $kind) {
        if (isset($overview['alert_counts'][$kind])) $overview['alert_counts'][$kind]++;
      }

      $overview['total'] += $total;
      $overview['duplicate_deduct'] += (int)($dist['duplicate_deduct'] ?? 0);
      $overview['labs'] += $dist['totals']['labs'];
      $overview['classrooms'] += $dist['totals']['classrooms'];
      $overview['places'] += $dist['totals']['places'] ?? 0;
      $overview['assets'] += $dist['totals']['assets'];
      foreach ($campuses as $c) {
        $key = $c['key'];
        if (!isset($overview['campuses'][$key])) {
          $overview['campuses'][$key] = [
            'key' => $key, 'name' => $c['name'],
            'labs' => 0, 'classrooms' => 0, 'places' => 0, 'assets' => 0, 'total' => 0,
            'labs_places' => 0, 'rooms_places' => 0, 'places_places' => 0, 'types' => 0,
          ];
        }
        $overview['campuses'][$key]['labs'] += $c['labs'];
        $overview['campuses'][$key]['classrooms'] += $c['classrooms'];
        $overview['campuses'][$key]['places'] += $c['places'] ?? 0;
        $overview['campuses'][$key]['assets'] += $c['assets'];
        $overview['campuses'][$key]['total'] += $c['total'];
        $overview['campuses'][$key]['labs_places'] += $c['labs_places'];
        $overview['campuses'][$key]['rooms_places'] += $c['rooms_places'];
        $overview['campuses'][$key]['places_places'] += $c['places_places'] ?? 0;
        if ($c['total'] > 0) $overview['campuses'][$key]['types']++;
      }
    }
    unset($dist);

    // أماكن مميزة بالإجمالي من الصفوف الخام (معمل/قاعة قد يحمل أكثر من نوع)
    foreach ((array)$rows['labs'] as $r) {
      if (isset($bySpec[(int)($r->spec_id ?? 0)])) {
        $overview['labs_places'][(int)($r->lab_id ?? 0)] = true;
      }
    }
    foreach ((array)$rows['classrooms'] as $r) {
      if (isset($bySpec[(int)($r->spec_id ?? 0)])) {
        if (in_array((string)($r->place_type ?? ''), ['warehouse', 'office'], true)) {
          $overview['places_places'][(int)($r->classroom_id ?? 0)] = true;
        } else {
          $overview['rooms_places'][(int)($r->classroom_id ?? 0)] = true;
        }
      }
    }
    $overview['labs_places'] = count($overview['labs_places']);
    $overview['rooms_places'] = count($overview['rooms_places']);
    $overview['places_places'] = count($overview['places_places']);

    $ovCampuses = array_values($overview['campuses']);
    foreach ($ovCampuses as &$c) {
      $c['share'] = $overview['total'] > 0
        ? (int)round($c['total'] * 100 / $overview['total']) : 0;
    }
    unset($c);
    usort($ovCampuses, function ($a, $b) {
      $aEmpty = ($a['name'] === '') ? 1 : 0;
      $bEmpty = ($b['name'] === '') ? 1 : 0;
      return ($aEmpty <=> $bEmpty) ?: (($b['total'] <=> $a['total'])
        ?: strnatcasecmp($a['name'], $b['name']));
    });
    $overview['campuses'] = $ovCampuses;

    return ['by_spec' => $bySpec, 'overview' => $overview];
  }

  /** نص تنبيه واحد بلغة الواجهة (للعرض والتصدير والطباعة) */
  private function distributionAlertText(array $alert): string
  {
    return match ($alert['kind'] ?? '') {
      'concentration' => t('dist_alert_concentration', [
        'share' => (int)($alert['share'] ?? 0),
        'campus' => (string)($alert['campus'] ?? ''),
        'count' => (int)($alert['count'] ?? 0),
      ]),
      'noloc' => t('dist_alert_noloc', ['count' => (int)($alert['count'] ?? 0)]),
      'override' => t('dist_alert_override', ['count' => (int)($alert['count'] ?? 0)]),
      'unused' => t('dist_alert_unused'),
      default => '',
    };
  }

  /** صفحة «أين يوجد؟» لنوع جهاز واحد: خريطة توزيعه الكاملة */
  public function specDistribution()
  {
    requireCan('device_types.view', 'dashboard/index');
    $this->syncSpecCatalog();
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $spec = null;
    foreach ($this->loadSpecs('') as $sp) {
      if ((int)($sp->id ?? 0) === $id) { $spec = $sp; break; }
    }
    if ($spec === null) {
      flash('asset_msg', t('specs_not_found'), 'alert alert-danger');
      redirect(url('assets/index', ['view' => 'catalog']));
      return;
    }
    $dist = $this->buildDistribution([$spec], $id)['by_spec'][$id] ?? null;
    $this->view('assets/spec_distribution', [
      'spec' => $spec,
      'dist' => $dist,
      'can_labs' => !function_exists('can') || can('labs.view'),
      'can_classrooms' => !function_exists('can') || can('classrooms.view'),
      'can_places' => !function_exists('can') || can('warehouses_offices.view'),
      'can_assets' => !function_exists('can') || can('assets.view'),
      'can_export' => !function_exists('can') || can('reports.export'),
      'compat_parts' => $this->compatPartsForSpec($id),
      'can_spare_parts' => !function_exists('can') || can('spare_parts.view'),
    ]);
  }

  /**
   * خريطة التوزيع البصرية: نظرة عامة ← أنواع الأجهزة ← المقرات ←
   * تفاصيل التوزيع. مربعات مقرات، والضغط يفتح المعامل والقاعات،
   * والضغط على مكان يفتح أنواعه. بلا spec_id كل الأنواع، ومعه
   * نوع واحد مظللة أماكنه بأعداده فقط.
   *
   * عدم تكرار العدّ: الإجمالي الخام = معامل + قاعات + أصول من
   * مصادرها المؤكدة بـspec_id. التكرار المؤكد بالرقم التسلسلي
   * (نفس السيريال بأصل وعنصر قاعة أو أصلين) يُخصم مرة واحدة من
   * الإجمالي الصافي ومن مقر/مكان النسخة الزائدة، ويُعرض بقائمة
   * تحذير. احتمال تكرار العهدة/المعمل (أصل موقعه معمل فيه نفس
   * النوع بمجموعاته) يُحذَّر منه ولا يُخصم لأنه غير مؤكد.
   */
  public function distributionMap()
  {
    requireCan('device_types.view', 'dashboard/index');
    $this->syncSpecCatalog();
    $allSpecs = $this->loadSpecs('');
    $rawSpecId = $_GET['spec_id'] ?? null;
    if ($rawSpecId !== null
        && (!is_scalar($rawSpecId) || !preg_match('/^\d+$/', trim((string)$rawSpecId)))) {
      flash('asset_msg', t('vmap_invalid_type'), 'alert alert-danger');
      redirect(url('assets/distribution_map'));
      return;
    }
    $rawCampus = $_GET['campus'] ?? null;
    if ($rawCampus !== null && !is_scalar($rawCampus)) {
      flash('asset_msg', t('vmap_invalid_campus'), 'alert alert-danger');
      redirect(url('assets/distribution_map'));
      return;
    }
    $specId = isset($_GET['spec_id']) ? (int)$_GET['spec_id'] : 0;
    $selected = null;
    foreach ($allSpecs as $sp) {
      if ((int)($sp->id ?? 0) === $specId) { $selected = $sp; break; }
    }
    if ($specId > 0 && $selected === null) {
      flash('asset_msg', t('specs_not_found'), 'alert alert-danger');
      redirect(url('assets/distribution_map'));
      return;
    }
    $specs = $selected !== null ? [$selected] : $allSpecs;
    $built = $this->buildDistribution($specs, $selected !== null ? $specId : null);
    $map = $this->buildVisualMap($specs, $built);
    $openCampus = trim((string)($rawCampus ?? ''));
    if ($openCampus !== '') {
      $campusKnown = false;
      foreach (($map['campuses'] ?? []) as $c) {
        if (mb_strtolower($openCampus) === (string)($c['key'] ?? '')) {
          $campusKnown = true;
          break;
        }
      }
      if (!$campusKnown) {
        flash('asset_msg', t('vmap_invalid_campus'), 'alert alert-danger');
        redirect(url('assets/distribution_map', $specId > 0 ? ['spec_id' => $specId] : []));
        return;
      }
    }
    $typeOptions = [];
    foreach ($allSpecs as $sp) {
      $typeOptions[] = [
        'id' => (int)($sp->id ?? 0),
        'name' => (string)($sp->name ?? ''),
        'total' => max(0, (int)($sp->devices_count ?? 0))
          + max(0, (int)($sp->classroom_devices ?? 0))
          + max(0, (int)($sp->place_devices ?? 0))
          + max(0, (int)($sp->assets_count ?? 0)),
      ];
    }
    usort($typeOptions, fn($a, $b) => ($b['total'] <=> $a['total'])
      ?: strnatcasecmp($a['name'], $b['name']));
    $this->view('assets/distribution_map', [
      'map' => $map,
      'selected' => $selected,
      'type_options' => $typeOptions,
      'open_campus' => $openCampus,
      'can_labs' => !function_exists('can') || can('labs.view'),
      'can_classrooms' => !function_exists('can') || can('classrooms.view'),
      'can_places' => !function_exists('can') || can('warehouses_offices.view'),
      'can_assets' => !function_exists('can') || can('assets.view'),
    ]);
  }

  /**
   * «رصد العهد العينية»: تقرير الإدارة هو الأصل؛ بنوده (رقم الصنف
   * واسم العين حرفياً) سجل مستقل تُربط به أنواع النظام، ورصيد
   * البند من أنواعه المرتبطة بمصادرها الأربعة (مجموعات المعامل +
   * بنود القاعات + المستودعات/المكاتب + الأصول الفردية) بعد خصم
   * التكرار المؤكد بالرقم التسلسلي مرة واحدة داخل البند.
   * الصفحة بصلاحية reports.view، وتفاصيل كل قسم بصلاحية قسمه ونطاق
   * مواقعه: مسؤول القسم يرى أرقام قسمه، وما حُجب يظهر رقماً واحداً
   * «خارج نطاقك» حتى يجمع الرصيد بدون تسمية أماكن محجوبة.
   */
  private function rasdFilters(): array
  {
    $place = trim((string)($_GET['place'] ?? ''));
    if (!in_array($place, ['lab', 'classroom', 'warehouse', 'office', 'asset'], true)) {
      $place = '';
    }
    $scalar = fn($k) => isset($_GET[$k]) && is_scalar($_GET[$k])
      ? trim((string)$_GET[$k]) : '';
    return [
      'q' => $scalar('q'),
      'campus' => $scalar('campus'),
      'building' => $scalar('building'),
      'place' => $place,
    ];
  }

  /** اسم العين ومواصفاتها بسطر واحد (للطباعة والتصدير) */
  private function rasdDisplayName($sp): array
  {
    $name = trim((string)($sp->name ?? ''));
    $brand = trim((string)($sp->brand ?? ''));
    $type = trim((string)($sp->type ?? ''));
    $head = $name;
    if ($brand !== '' && mb_stripos($head, $brand) === false) {
      $head = trim($brand . ' ' . $head);
    }
    if ($type !== '' && mb_stripos($head, $type) === false) {
      $head = trim($type . ' ' . $head);
    }
    $bits = [];
    foreach (['cpu', 'gpu', 'ram', 'storage', 'os', 'network', 'psu'] as $f) {
      $v = trim((string)($sp->$f ?? ''));
      if ($v !== '' && mb_stripos($head, $v) === false) {
        $bits[] = $v;
      }
    }
    return ['head' => $head !== '' ? $head : '—', 'specs' => implode(' / ', $bits)];
  }

  private function rasdData(array $f): array
  {
    $model = $this->deviceSpecModel();
    $specs = $this->loadSpecs('');
    $specById = [];
    foreach ($specs as $sp) {
      $specById[(int)($sp->id ?? 0)] = $sp;
    }
    $items = [];
    $links = [];
    if ($model && method_exists($model, 'rasdItems')) {
      try {
        $items = $model->rasdItems() ?: [];
        $links = $model->rasdLinks() ?: [];
      } catch (Throwable $e) {
        error_log('[AssetsController::rasdData items] ' . $e->getMessage());
      }
    }
    $itemById = [];
    foreach ($items as $item) {
      $itemById[(int)$item->id] = $item;
    }
    $specsByItem = [];
    foreach ($links as $specId => $itemId) {
      if (isset($itemById[(int)$itemId], $specById[(int)$specId])) {
        $specsByItem[(int)$itemId][] = (int)$specId;
      }
    }
    $rows = ['labs' => [], 'classrooms' => [], 'assets' => [], 'locations' => []];
    $extrasRaw = ['monitors' => [], 'unlinked_items' => [], 'unlinked_groups' => []];
    if ($model) {
      try {
        if (method_exists($model, 'distributionRows')) {
          $rows = array_merge($rows, (array)$model->distributionRows());
        }
        if (method_exists($model, 'rasdExtras')) {
          $extrasRaw = array_merge($extrasRaw, (array)$model->rasdExtras());
        }
      } catch (Throwable $e) {
        error_log('[AssetsController::rasdData] ' . $e->getMessage());
      }
    }
    $scope = $this->distributionScope();
    $locById = [];
    foreach ((array)$rows['locations'] as $loc) {
      $locById[(int)($loc->id ?? 0)] = $loc;
    }
    // مبنى الموقع: سلف نوعه Building، وإلا بادئة مبنى باسم المعمل
    $buildingOf = function (int $locId, string $fallbackName = '') use ($locById): string {
      $cur = $locById[$locId] ?? null;
      $guard = 0;
      while ($cur !== null && $guard++ < 30) {
        if (strcasecmp(trim((string)($cur->type ?? '')), 'Building') === 0) {
          return trim((string)($cur->name_ar ?? ''));
        }
        $parent = (int)($cur->parent_id ?? 0);
        $cur = $parent > 0 ? ($locById[$parent] ?? null) : null;
      }
      if ($fallbackName !== '' && class_exists('Lab')
          && method_exists('Lab', 'normalizeIdentity')) {
        [$prefix] = Lab::normalizeIdentity($fallbackName);
        return trim((string)$prefix);
      }
      return '';
    };
    $matches = function (string $campus, string $building, string $kind) use ($f): bool {
      if ($f['campus'] !== '' && mb_strtolower(trim($campus)) !== mb_strtolower($f['campus'])) {
        return false;
      }
      if ($f['building'] !== '' && mb_strtolower(trim($building)) !== mb_strtolower($f['building'])) {
        return false;
      }
      if ($f['place'] !== '' && $f['place'] !== $kind) {
        return false;
      }
      return true;
    };

    // كل حدوث: نوع + مصدر + كمية + مقر/مبنى + ظهور بالنطاق + مطابقة فلتر
    $occ = [];
    $campusOptions = [];
    $buildingOptions = [];
    $noteOptions = function (string $campus, string $building, bool $visible)
      use (&$campusOptions, &$buildingOptions): void {
      if (!$visible) return;
      if (trim($campus) !== '') $campusOptions[trim($campus)] = true;
      if (trim($building) !== '') $buildingOptions[trim($building)] = true;
    };

    foreach ((array)$rows['labs'] as $r) {
      $sid = (int)($r->spec_id ?? 0);
      $qty = max(0, (int)($r->devices ?? 0));
      if (!isset($specById[$sid]) || $qty <= 0) continue;
      $campus = trim((string)($r->campus ?? ''));
      if ($campus === '') {
        $campus = $this->distributionCampusOfLocation((int)($r->location_id ?? 0), $locById);
      }
      $building = $buildingOf((int)($r->location_id ?? 0), (string)($r->lab_name ?? ''));
      $visible = !empty($scope['can_labs'])
        && (($scope['lab_locs'] ?? null) === null
            || isset($scope['lab_loc_set'][(int)($r->location_id ?? 0)]));
      $noteOptions($campus, $building, $visible);
      $occ[] = [
        'spec_id' => $sid, 'bucket' => 'labs', 'kind' => 'lab', 'qty' => $qty,
        'campus' => $campus, 'building' => $building, 'visible' => $visible,
        'matches' => $matches($campus, $building, 'lab'),
        'serial' => '', 'detail_key' => 'lab:' . (int)($r->lab_id ?? 0),
        'detail' => ['kind' => 'lab', 'name' => (string)($r->lab_name ?? ''),
                     'campus' => $campus, 'building' => $building, 'qty' => $qty],
      ];
    }

    foreach ((array)$rows['classrooms'] as $r) {
      $sid = (int)($r->spec_id ?? 0);
      $qty = max(0, (int)($r->quantity ?? 0));
      // كمية صفر لا تمثل جهازاً فلا تدخل الرصيد ولا تخفي مكرراً
      if (!isset($specById[$sid]) || $qty <= 0) continue;
      $kind = in_array((string)($r->place_type ?? 'classroom'),
        ['warehouse', 'office'], true) ? (string)$r->place_type : 'classroom';
      $bucket = $kind === 'classroom' ? 'classrooms' : 'places';
      $campus = trim((string)($r->campus ?? ''));
      if ($campus === '') {
        $campus = $this->distributionCampusOfLocation((int)($r->location_id ?? 0), $locById);
      }
      $building = trim((string)($r->building ?? ''));
      if ($building === '') {
        $building = $buildingOf((int)($r->location_id ?? 0));
      }
      $visible = !empty($scope[$kind === 'classroom' ? 'can_classrooms' : 'can_places'])
        && $this->distributionRoomVisible($r, $scope);
      $noteOptions($campus, $building, $visible);
      $occ[] = [
        'spec_id' => $sid, 'bucket' => $bucket, 'kind' => $kind, 'qty' => $qty,
        'campus' => $campus, 'building' => $building, 'visible' => $visible,
        'matches' => $matches($campus, $building, $kind),
        'serial' => trim((string)($r->serial ?? '')),
        'detail_key' => $kind . ':' . (int)($r->classroom_id ?? 0),
        'detail' => ['kind' => $kind, 'name' => (string)($r->room_name ?? ''),
                     'campus' => $campus, 'building' => $building, 'qty' => $qty,
                     'serial' => trim((string)($r->serial ?? ''))],
        'item_id' => (int)($r->item_id ?? 0), 'asset_id' => 0,
      ];
    }

    foreach ((array)$rows['assets'] as $r) {
      $sid = (int)($r->spec_id ?? 0);
      if (!isset($specById[$sid])) continue;
      $locId = (int)($r->location_id ?? 0);
      $campus = $this->distributionCampusOfLocation($locId, $locById);
      $building = $buildingOf($locId);
      $visible = !empty($scope['can_assets']) && $this->distributionAssetVisible($r, $scope);
      $noteOptions($campus, $building, $visible);
      $occ[] = [
        'spec_id' => $sid, 'bucket' => 'assets', 'kind' => 'asset', 'qty' => 1,
        'campus' => $campus, 'building' => $building, 'visible' => $visible,
        'matches' => $matches($campus, $building, 'asset'),
        'serial' => trim((string)($r->serial_no ?? '')),
        'detail_key' => 'asset:' . (int)($r->id ?? 0),
        'detail' => ['kind' => 'asset',
                     'name' => (string)(($r->asset_tag ?? '') !== ''
                       ? $r->asset_tag : ('#' . (int)($r->id ?? 0))),
                     'campus' => $campus, 'building' => $building, 'qty' => 1,
                     'serial' => trim((string)($r->serial_no ?? '')),
                     'location' => (string)($r->location_name ?? ''),
                     'assigned' => (string)($r->assigned_name ?? '')],
        'item_id' => 0, 'asset_id' => (int)($r->id ?? 0),
      ];
    }

    // خصم التكرار المؤكد عالمياً قبل النطاق والفلاتر حتى لا يتغير
    // الخصم حسب المستخدم: نفس السيريال الحقيقي ينحسب مرة واحدة
    // داخل البند الواحد حتى لو ظهر بنوعين مرتبطين به، وداخل النوع
    // الواحد إن لم يُربط ببند بعد (placeholder لا يُعدّ مكرراً).
    $serialRows = [];
    foreach ($occ as $i => $o) {
      if ($o['kind'] === 'lab' || $o['serial'] === '') continue;
      $linkedItem = (int)($links[$o['spec_id']] ?? 0);
      $serialRows[] = [
        'kind' => $o['kind'] === 'asset' ? 'asset'
          : ($o['kind'] === 'classroom' ? 'classroom' : 'place'),
        'spec_id' => $o['spec_id'], 'serial' => $o['serial'],
        'group_key' => $linkedItem > 0 ? 'item:' . $linkedItem : 'spec:' . $o['spec_id'],
        'asset_id' => (int)($o['asset_id'] ?? 0),
        'item_id' => (int)($o['item_id'] ?? 0),
        'quantity' => $o['qty'], 'occ' => $i,
      ];
    }
    $dedup = class_exists('DeviceSpec')
      ? DeviceSpec::duplicateExtras($serialRows)
      : ['extras' => [], 'duplicates' => []];
    $deductByGroup = [];
    foreach ($dedup['extras'] as $extra) {
      $i = (int)($extra['occ'] ?? -1);
      if (!isset($occ[$i])) continue;
      $occ[$i]['qty'] = max(0, $occ[$i]['qty'] - 1);
      $occ[$i]['detail']['qty'] = max(0, (int)$occ[$i]['detail']['qty'] - 1);
      $occ[$i]['duplicate_deducted'] = true;
      if ($occ[$i]['matches']) {
        $g = (string)($extra['group_key'] ?? '');
        $deductByGroup[$g] = ($deductByGroup[$g] ?? 0) + 1;
      }
    }

    // التجميع: ببند التقرير للأنواع المرتبطة، وبالنوع لغير المرتبطة
    $q = mb_strtolower(trim($f['q']));
    $blankAgg = ['labs' => 0, 'classrooms' => 0, 'places' => 0,
                 'assets' => 0, 'hidden' => 0, 'detail' => []];
    $byItem = [];
    $bySpec = [];
    foreach ($occ as $o) {
      if (!$o['matches']) continue;
      $itemId = (int)($links[$o['spec_id']] ?? 0);
      if ($itemId > 0 && isset($itemById[$itemId])) {
        if (!isset($byItem[$itemId])) $byItem[$itemId] = $blankAgg;
        $agg = &$byItem[$itemId];
      } else {
        if (!isset($bySpec[$o['spec_id']])) $bySpec[$o['spec_id']] = $blankAgg;
        $agg = &$bySpec[$o['spec_id']];
      }
      if (!$o['visible']) {
        $agg['hidden'] += $o['qty'];
        unset($agg);
        continue;
      }
      $agg[$o['bucket']] += $o['qty'];
      $key = $o['detail_key'] . ':' . $o['spec_id'];
      if (!isset($agg['detail'][$key])) {
        $agg['detail'][$key] = $o['detail'];
        $agg['detail'][$key]['qty'] = 0;
        $agg['detail'][$key]['serials'] = [];
        $agg['detail'][$key]['spec_id'] = $o['spec_id'];
        $agg['detail'][$key]['spec_name'] = $this->rasdDisplayName($specById[$o['spec_id']])['head'];
      }
      $agg['detail'][$key]['qty'] += $o['qty'];
      if (($o['detail']['serial'] ?? '') !== '') {
        $agg['detail'][$key]['serials'][] = $o['detail']['serial']
          . (!empty($o['duplicate_deducted']) ? ' *' : '');
      }
      if ($o['kind'] === 'asset') {
        $agg['detail'][$key]['location'] = $o['detail']['location'] ?? '';
        $agg['detail'][$key]['assigned'] = $o['detail']['assigned'] ?? '';
      }
      unset($agg);
    }
    $finishAgg = function (array $agg): array {
      $detail = array_values(array_filter($agg['detail'],
        fn($d) => (int)$d['qty'] > 0 || $d['kind'] === 'asset'));
      $kindOrder = ['lab' => 0, 'classroom' => 1, 'warehouse' => 2, 'office' => 3, 'asset' => 4];
      usort($detail, fn($a, $b) => (($kindOrder[$a['kind']] ?? 9) <=> ($kindOrder[$b['kind']] ?? 9))
        ?: strnatcasecmp((string)$a['campus'], (string)$b['campus'])
        ?: strnatcasecmp((string)$a['name'], (string)$b['name']));
      $agg['detail'] = $detail;
      $agg['balance'] = $agg['labs'] + $agg['classrooms'] + $agg['places'] + $agg['assets'];
      return $agg;
    };

    // صفوف بنود التقرير: كلها تظهر، وبند بلا مطابقة رصيده صفر
    $outRows = [];
    foreach ($items as $item) {
      $itemId = (int)$item->id;
      $agg = $finishAgg($byItem[$itemId] ?? $blankAgg);
      $linkedSpecs = [];
      foreach (($specsByItem[$itemId] ?? []) as $sid) {
        if (!isset($specById[$sid])) continue;
        $linkedSpecs[] = ['id' => $sid,
          'name' => $this->rasdDisplayName($specById[$sid])['head']];
      }
      if ($q !== '') {
        $hay = mb_strtolower((string)$item->name . ' ' . (string)($item->item_number ?? '')
          . ' ' . implode(' ', array_column($linkedSpecs, 'name')));
        if (mb_strpos($hay, $q) === false) continue;
      }
      $outRows[] = array_merge($agg, [
        'item' => $item, 'item_id' => $itemId,
        'item_number' => trim((string)($item->item_number ?? '')),
        'name' => (string)$item->name,
        'linked_specs' => $linkedSpecs,
        'official_balance' => isset($item->official_balance) && $item->official_balance !== null
          ? (int)$item->official_balance : null,
        'location' => trim((string)($item->location ?? '')),
        'unmatched' => $linkedSpecs === [],
        'duplicate_deduct' => (int)($deductByGroup['item:' . $itemId] ?? 0),
      ]);
    }

    foreach ($outRows as &$row) {
      $row['diff'] = $row['official_balance'] === null
        ? null : $row['balance'] - $row['official_balance'];
    }
    unset($row);

    // أنواع النظام بلا بند تقرير: قسم «غير مطابقة» بعدّاد وربط سريع
    $unmatchedSpecs = [];
    foreach ($bySpec as $sid => $aggRaw) {
      $agg = $finishAgg($aggRaw);
      if ($agg['balance'] <= 0 && $agg['hidden'] <= 0) continue;
      $sp = $specById[$sid];
      $disp = $this->rasdDisplayName($sp);
      if ($q !== '') {
        $hay = mb_strtolower($disp['head'] . ' ' . (string)($sp->cpu ?? '')
          . ' ' . (string)($sp->gpu ?? ''));
        if (mb_strpos($hay, $q) === false) continue;
      }
      $unmatchedSpecs[] = array_merge($agg, [
        'spec' => $sp, 'spec_id' => $sid, 'name' => $disp['head'],
        'specs' => $disp['specs'],
        'duplicate_deduct' => (int)($deductByGroup['spec:' . $sid] ?? 0),
      ]);
    }
    usort($unmatchedSpecs, fn($a, $b) => (($b['balance'] + $b['hidden']) <=> ($a['balance'] + $a['hidden']))
      ?: strnatcasecmp($a['name'], $b['name']));
    $unlinkedZeroCount = 0;
    foreach ($specs as $sp) {
      $sid = (int)($sp->id ?? 0);
      if ($sid > 0 && !isset($links[$sid]) && !isset($bySpec[$sid])) {
        $unlinkedZeroCount++;
      }
    }

    // اقتراحات مطابقة بالاسم (لا ربط تلقائي: يقبلها المستخدم بضغطة)
    $unlinkedSpecOptions = [];
    foreach ($specs as $sp) {
      $sid = (int)($sp->id ?? 0);
      if ($sid <= 0 || isset($links[$sid])) continue;
      $unlinkedSpecOptions[] = ['id' => $sid,
        'name' => $this->rasdDisplayName($sp)['head']];
    }
    usort($unlinkedSpecOptions, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
    foreach ($outRows as &$row) {
      $row['suggestions'] = $this->rasdSuggest($row['name'], $unlinkedSpecOptions);
    }
    unset($row);
    // قبول جماعي: أعلى اقتراح بثقة عالية لكل بند غير مطابق، بشرط
    // ألا يكون النوع نفسه الأعلى لبندين (تعارض يحتاج مراجعة يدوية)
    $bulk = [];
    $bulkSpecUse = [];
    foreach ($outRows as $row) {
      if (!$row['unmatched'] || empty($row['suggestions'])) continue;
      $top = $row['suggestions'][0];
      if (($top['confidence'] ?? '') !== 'high') continue;
      // تعادل مرشحين بنفس الدرجة يحتاج مراجعة يدوية لا قبولاً جماعياً
      if (isset($row['suggestions'][1])
          && (int)$row['suggestions'][1]['score'] >= (int)$top['score']) continue;
      $bulk[] = ['item_id' => $row['item_id'], 'item_name' => $row['name'],
                 'item_number' => $row['item_number'],
                 'spec_id' => (int)$top['id'], 'spec_name' => (string)$top['name'],
                 'pct' => (int)$top['pct']];
      $bulkSpecUse[(int)$top['id']] = ($bulkSpecUse[(int)$top['id']] ?? 0) + 1;
    }
    $bulk = array_values(array_filter($bulk,
      fn($b) => ($bulkSpecUse[$b['spec_id']] ?? 0) === 1));
    $itemOptions = array_map(fn($r) => ['id' => $r['item_id'],
      'name' => ($r['item_number'] !== '' ? $r['item_number'] . ' — ' : '') . $r['name'],
      'raw_name' => $r['name']], $outRows);
    foreach ($unmatchedSpecs as &$row) {
      $row['suggestions'] = $this->rasdSuggest($row['name'],
        array_map(fn($o) => ['id' => $o['id'], 'name' => $o['raw_name']], $itemOptions));
    }
    unset($row);

    // ما لم يدخل الرصيد: شاشات مستقلة + بنود بلا نوع (بنفس النطاق والفلاتر)
    $extras = ['monitors' => [], 'monitors_total' => 0,
               'unlinked' => [], 'unlinked_total' => 0, 'hidden' => 0];
    $extraQ = function (array $parts) use ($q): bool {
      return $q === '' || mb_strpos(mb_strtolower(implode(' ', $parts)), $q) !== false;
    };
    foreach ((array)$extrasRaw['monitors'] as $r) {
      $qty = max(0, (int)($r->monitors ?? 0));
      if ($qty <= 0) continue;
      $campus = trim((string)($r->campus ?? ''));
      $building = $buildingOf((int)($r->location_id ?? 0), (string)($r->lab_name ?? ''));
      if (!$matches($campus, $building, 'lab')) continue;
      if (!$extraQ([(string)($r->monitor_type ?? ''), (string)($r->lab_name ?? '')])) continue;
      $visible = !empty($scope['can_labs'])
        && (($scope['lab_locs'] ?? null) === null
            || isset($scope['lab_loc_set'][(int)($r->location_id ?? 0)]));
      $noteOptions($campus, $building, $visible);
      if (!$visible) { $extras['hidden'] += $qty; continue; }
      $extras['monitors'][] = [
        'name' => trim((string)($r->monitor_type ?? '')),
        'place' => (string)($r->lab_name ?? ''), 'campus' => $campus,
        'building' => $building, 'qty' => $qty,
      ];
      $extras['monitors_total'] += $qty;
    }
    foreach ((array)$extrasRaw['unlinked_groups'] as $r) {
      $qty = max(0, (int)($r->device_count ?? 0));
      if ($qty <= 0) continue;
      $campus = trim((string)($r->campus ?? ''));
      $building = $buildingOf((int)($r->location_id ?? 0), (string)($r->lab_name ?? ''));
      if (!$matches($campus, $building, 'lab')) continue;
      if (!$extraQ([(string)($r->device_type ?? ''), (string)($r->lab_name ?? '')])) continue;
      $visible = !empty($scope['can_labs'])
        && (($scope['lab_locs'] ?? null) === null
            || isset($scope['lab_loc_set'][(int)($r->location_id ?? 0)]));
      $noteOptions($campus, $building, $visible);
      if (!$visible) { $extras['hidden'] += $qty; continue; }
      $extras['unlinked'][] = [
        'kind' => 'lab', 'name' => (string)($r->device_type ?? ''),
        'place' => (string)($r->lab_name ?? ''), 'campus' => $campus,
        'building' => $building, 'qty' => $qty, 'unlinked_flag' => false,
      ];
      $extras['unlinked_total'] += $qty;
    }
    foreach ((array)$extrasRaw['unlinked_items'] as $r) {
      $qty = max(0, (int)($r->quantity ?? 0));
      if ($qty <= 0) continue;
      $kind = in_array((string)($r->place_type ?? 'classroom'),
        ['warehouse', 'office'], true) ? (string)$r->place_type : 'classroom';
      $campus = trim((string)($r->campus ?? ''));
      if ($campus === '') {
        $campus = $this->distributionCampusOfLocation((int)($r->location_id ?? 0), $locById);
      }
      $building = trim((string)($r->building ?? ''));
      if ($building === '') {
        $building = $buildingOf((int)($r->location_id ?? 0));
      }
      if (!$matches($campus, $building, $kind)) continue;
      $label = trim((string)($r->brand_model ?? ''));
      if ($label === '') {
        $label = class_exists('Classroom')
          ? Classroom::itemTypeLabel((string)($r->item_type ?? ''))
          : (string)($r->item_type ?? '');
      }
      if (!$extraQ([$label, (string)($r->room_name ?? '')])) continue;
      $visible = !empty($scope[$kind === 'classroom' ? 'can_classrooms' : 'can_places'])
        && $this->distributionRoomVisible($r, $scope);
      $noteOptions($campus, $building, $visible);
      if (!$visible) { $extras['hidden'] += $qty; continue; }
      $extras['unlinked'][] = [
        'kind' => $kind, 'name' => $label,
        'place' => (string)($r->room_name ?? ''), 'campus' => $campus,
        'building' => $building, 'qty' => $qty,
        'unlinked_flag' => !empty($r->spec_unlinked),
      ];
      $extras['unlinked_total'] += $qty;
    }


    $totals = ['labs' => 0, 'classrooms' => 0, 'places' => 0, 'assets' => 0,
               'balance' => 0, 'hidden' => 0, 'items' => count($outRows),
               'unmatched_items' => 0, 'matched_items' => 0, 'zero_items' => 0,
               'missing_item_number' => 0, 'diff_items' => 0,
               'duplicate_deduct' => 0,
               'unmatched_specs' => count($unmatchedSpecs),
               'unmatched_balance' => 0, 'unmatched_hidden' => 0,
               'unlinked_zero' => $unlinkedZeroCount];
    foreach ($outRows as $row) {
      foreach (['labs', 'classrooms', 'places', 'assets', 'balance', 'hidden',
                'duplicate_deduct'] as $k) {
        $totals[$k] += (int)$row[$k];
      }
      if ($row['unmatched']) $totals['unmatched_items']++;
      else $totals['matched_items']++;
      if ((int)$row['balance'] === 0) $totals['zero_items']++;
      if ($row['diff'] !== null && $row['diff'] !== 0) $totals['diff_items']++;
      if ($row['item_number'] === '') $totals['missing_item_number']++;
    }
    foreach ($unmatchedSpecs as $row) {
      $totals['unmatched_balance'] += (int)$row['balance'];
      $totals['unmatched_hidden'] += (int)$row['hidden'];
    }
    $campuses = array_keys($campusOptions);
    $buildings = array_keys($buildingOptions);
    sort($campuses, SORT_NATURAL);
    sort($buildings, SORT_NATURAL);

    return [
      'rows' => $outRows, 'totals' => $totals, 'extras' => $extras,
      'unmatched_specs' => $unmatchedSpecs,
      'bulk_suggestions' => $bulk,
      'unlinked_spec_options' => $unlinkedSpecOptions,
      'item_options' => $itemOptions,
      'campuses' => $campuses, 'buildings' => $buildings,
      'can' => [
        'labs' => !empty($scope['can_labs']),
        'classrooms' => !empty($scope['can_classrooms']),
        'places' => !empty($scope['can_places']),
        'assets' => !empty($scope['can_assets']),
        'export' => !function_exists('can') || can('reports.export'),
        'edit' => function_exists('can') && can('device_types.edit'),
      ],
    ];
  }

  /** رموز اسم مطبّعة للمطابقة: عربي مبسط + إنجليزي صغير بلا علامات */
  private function rasdTokens(string $name): array
  {
    static $cache = [];
    if (isset($cache[$name])) return $cache[$name];
    $v = mb_strtolower(trim($name));
    $v = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $v) ?? $v;
    $v = strtr($v, ['ة' => 'ه', 'ى' => 'ي', 'إ' => 'ا', 'أ' => 'ا', 'آ' => 'ا', 'ؤ' => 'و', 'ئ' => 'ي']);
    $parts = preg_split('/[^\p{L}\p{N}]+/u', $v) ?: [];
    $stop = ['في', 'من', 'الي', 'على', 'مع', 'the', 'and', 'for'];
    $out = [];
    foreach ($parts as $part) {
      $part = trim($part);
      if ($part === '' || in_array($part, $stop, true)) continue;
      if (mb_strlen($part) > 3 && mb_strpos($part, 'ال') === 0) {
        $part = mb_substr($part, 2);
      }
      $out[$part] = true;
    }
    return $cache[$name] = array_keys($out);
  }

  /**
   * أقرب الأسماء لاسم معطى بتقاطع الرموز (الموديل/الشركة أثقل)،
   * اقتراح فقط يعرضه المستخدم ويقبله أو يعدّله، بلا ربط تلقائي.
   *
   * @param array<int,array{id:int,name:string}> $candidates
   * @return array<int,array{id:int,name:string,score:int}>
   */
  private function rasdSuggest(string $name, array $candidates): array
  {
    $tokens = $this->rasdTokens($name);
    if ($tokens === []) return [];
    $weight = fn(string $tok): int => preg_match('/[0-9]/', $tok) ? 3
      : (preg_match('/^[a-z]+$/', $tok) ? 2 : 1);
    $maxScore = array_sum(array_map($weight, $tokens));
    $scored = [];
    foreach ($candidates as $cand) {
      $candTokens = $this->rasdTokens((string)$cand['name']);
      if ($candTokens === []) continue;
      $score = 0;
      foreach ($tokens as $tok) {
        if (in_array($tok, $candTokens, true)) {
          // رموز الموديل (فيها رقم أو لاتينية) أدلّ من كلمات الفئة
          $score += preg_match('/[0-9]/', $tok) ? 3
            : (preg_match('/^[a-z]+$/', $tok) ? 2 : 1);
        }
      }
      if ($score >= 2) {
        $pct = $maxScore > 0 ? (int)round($score * 100 / $maxScore) : 0;
        $matched = count(array_intersect($tokens, $candTokens));
        // اسم من كلمة واحدة (HP) لا يصير ثقة عالية لأي نوع يحملها
        $scored[] = ['id' => (int)$cand['id'], 'name' => (string)$cand['name'],
                     'score' => $score, 'pct' => $pct, 'matched' => $matched,
                     'confidence' => ($pct >= 65 && $matched >= 2) ? 'high'
                       : ($pct >= 40 ? 'medium' : 'low')];
      }
    }
    usort($scored, fn($a, $b) => ($b['score'] <=> $a['score'])
      ?: strnatcasecmp($a['name'], $b['name']));
    return array_slice($scored, 0, 3);
  }

  private function rasdLocationLabel(array $f): string
  {
    $label = t('print_template_department');
    if ($f['campus'] !== '') {
      $label .= ' — ' . $f['campus'];
    }
    if ($f['building'] !== '') {
      $label .= ' — ' . $f['building'];
    }
    // فلتر بحث/نوع مكان يظهر على الورقة حتى لا تُقرأ كتقرير كامل
    if (($f['place'] ?? '') !== '') {
      $label .= ' — ' . t('rasd_filter_place') . ': ' . t('rasd_place_' . $f['place']);
    }
    if (($f['q'] ?? '') !== '') {
      $label .= ' — ' . t('rasd_filtered_by', ['q' => $f['q']]);
    }
    return $label;
  }

  public function rasd()
  {
    requireCan('reports.view', 'dashboard/index');
    $this->syncSpecCatalog();
    $filters = $this->rasdFilters();
    $data = $this->rasdData($filters);
    $tab = trim((string)($_GET['tab'] ?? '')) === 'match' ? 'match' : 'report';
    $preview = null;
    if ($tab === 'match' && trim((string)($_GET['import'] ?? '')) === 'preview'
        && is_array($_SESSION['rasd_import_preview'] ?? null)) {
      $preview = $_SESSION['rasd_import_preview'];
    }
    $this->view('assets/rasd', array_merge($data, [
      'filters' => $filters, 'tab' => $tab, 'import_preview' => $preview,
    ]));
  }

  /** طباعة A4 بقالب تقرير الإدارة: م | رقم الصنف | الأعيان | الموقع | الرصيد */
  public function rasdPrint()
  {
    requireCan('reports.view', 'dashboard/index');
    requireCan('reports.export', 'reports/rasd');
    $this->syncSpecCatalog();
    $filters = $this->rasdFilters();
    $data = $this->rasdData($filters);
    // الرسمي يعرض بنود التقرير كلها كما أُدخلت، وبند بلا مطابقة
    // يظهر برصيد صفر حتى يُطابق، بنطاق المستخدم نفسه
    $this->view('assets/rasd_print', array_merge($data, [
      'filters' => $filters,
      'location_label' => $this->rasdLocationLabel($filters),
      'show_diff' => trim((string)($_GET['diff'] ?? '')) === '1',
    ]));
  }

  /** تصدير Excel: ورقة رسمية بأعمدة تقرير الإدارة + ورقة تفصيل + ما لم يدخل */
  public function rasdExport()
  {
    requireCan('reports.view', 'dashboard/index');
    requireCan('reports.export', 'reports/rasd');
    $this->syncSpecCatalog();
    $filters = $this->rasdFilters();
    $data = $this->rasdData($filters);
    $location = $this->rasdLocationLabel($filters);

    $official = [[t('rasd_col_no'), t('rasd_item_number'), t('rasd_col_items'),
                  t('rasd_col_location'), t('rasd_balance')]];
    // خارج النطاق رقم إجمالي واحد بالملاحظة، لا عمود لكل بند
    $detail = [[t('rasd_item_number'), t('rasd_col_items'), t('rasd_col_labs'),
                t('rasd_col_classrooms'), t('rasd_col_places'), t('rasd_col_custody'),
                t('rasd_balance'), t('rasd_linked_types'),
                t('rasd_official_balance'), t('rasd_diff')]];
    $n = 0;
    foreach ($data['rows'] as $row) {
      $rowLocation = $row['location'] !== '' && $filters['campus'] === ''
        && $filters['building'] === '' ? $row['location'] : $location;
      $official[] = [++$n, $row['item_number'], $row['name'], $rowLocation, $row['balance']];
      $detail[] = [$row['item_number'], $row['name'], $row['labs'], $row['classrooms'],
                   $row['places'], $row['assets'], $row['balance'],
                   implode('؛ ', array_column($row['linked_specs'], 'name')),
                   $row['official_balance'] === null ? '' : $row['official_balance'],
                   $row['diff'] === null ? '' : $row['diff']];
    }
    $official[] = ['', '', t('rasd_total'), '', $data['totals']['balance']];
    if ((int)$data['totals']['hidden'] > 0) {
      $official[] = ['', '', t('rasd_hidden_note', ['count' => $data['totals']['hidden']]), '', ''];
    }

    $outside = [[t('rasd_outside_kind'), t('rasd_col_items'), t('rasd_col_location'),
                 t('rasd_col_campus'), t('rasd_col_building'), t('rasd_count')]];
    foreach ($data['unmatched_specs'] as $u) {
      $outside[] = [t('rasd_unmatched_spec_kind'),
        $u['name'] . ($u['specs'] !== '' ? ' — ' . $u['specs'] : ''),
        '', '', '', $u['balance']];
    }
    foreach ($data['extras']['monitors'] as $m) {
      $outside[] = [t('rasd_outside_monitors'),
        $m['name'] !== '' ? $m['name'] : t('rasd_monitors_generic'),
        $m['place'], $m['campus'], $m['building'], $m['qty']];
    }
    foreach ($data['extras']['unlinked'] as $u) {
      $outside[] = [t('rasd_outside_unlinked'), $u['name'], $u['place'],
                    $u['campus'], $u['building'], $u['qty']];
    }

    $sheets = [
      ['name' => t('rasd_title'), 'rows' => $official,
       'widths' => [8, 22, 64, 42, 12], 'filter' => true],
      ['name' => t('rasd_sheet_detail'), 'rows' => $detail,
       'widths' => [22, 64, 12, 12, 16, 14, 12, 44, 16, 10], 'filter' => true],
      ['name' => t('rasd_outside_title'), 'rows' => $outside,
       'widths' => [26, 44, 30, 24, 24, 12], 'filter' => true],
    ];
    $stamp = date('Y-m-d_His');
    $xlsx = ExcelExport::build($sheets, true);
    if (class_exists('ActionLog')) {
      try {
        ActionLog::record([
          'module' => 'reports', 'action_type' => 'export', 'item_id' => 0,
          'item_name' => t('rasd_title'),
          'note' => t('rasd_export_log', [
            'count' => count($data['rows']),
            'format' => $xlsx !== null ? 'XLSX' : 'CSV',
          ]),
        ]);
      } catch (Throwable $e) {
      }
    }
    ExcelExport::send($xlsx, $sheets, 'rasd_uhad_' . $stamp, $official);
  }

  /** بوابة تعديل المطابقة: تقارير + تحرير أنواع الأجهزة، مع CSRF */
  private function rasdEditGate(): void
  {
    requireCan('reports.view', 'dashboard/index');
    requireCan('device_types.edit', 'reports/rasd');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('reports/rasd', ['tab' => 'match']));
      return;
    }
    verify_csrf(url('reports/rasd', ['tab' => 'match']));
  }

  private function rasdBack(string $msgKey, bool $ok = true, array $params = []): void
  {
    flash('rasd_msg', t($msgKey, $params), $ok ? 'alert alert-success' : 'alert alert-danger');
    redirect(url('reports/rasd', ['tab' => 'match']));
  }

  /** إضافة/تعديل بند تقرير (رقم الصنف + اسم العين حرفياً) */
  public function rasdItemSave()
  {
    $this->rasdEditGate();
    $model = $this->deviceSpecModel();
    if (!$model || !method_exists($model, 'saveRasdItem')) {
      $this->rasdBack('rasd_save_failed', false);
      return;
    }
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = trim((string)($_POST['name'] ?? ''));
    if ($name === '') {
      $this->rasdBack('rasd_item_name_required', false);
      return;
    }
    $officialRaw = trim((string)($_POST['official_balance'] ?? ''));
    $result = $model->saveRasdItem($id, (string)($_POST['item_number'] ?? ''), $name, [
      'official_balance' => $officialRaw === '' ? null : max(0, (int)$officialRaw),
      'location' => trim((string)($_POST['location'] ?? '')),
    ]);
    if ($result === -1) {
      $this->rasdBack('rasd_item_number_clash', false);
    } elseif ($result > 0) {
      $this->logSpecAction($id > 0 ? 'update' : 'create', $result,
        t('rasd_title') . ': ' . $name);
      $this->rasdBack($id > 0 ? 'rasd_item_updated' : 'rasd_item_created');
    } else {
      $this->rasdBack('rasd_save_failed', false);
    }
  }

  public function rasdItemDelete()
  {
    $this->rasdEditGate();
    $model = $this->deviceSpecModel();
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $ok = $model && method_exists($model, 'deleteRasdItem')
      && $model->deleteRasdItem($id);
    if ($ok) {
      $this->logSpecAction('delete', $id, t('rasd_title'));
    }
    $this->rasdBack($ok ? 'rasd_item_deleted' : 'rasd_save_failed', (bool)$ok);
  }

  /** ربط نوع ببند أو فك ربطه (قبول الاقتراح يمر من هنا بضغطة) */
  public function rasdLink()
  {
    $this->rasdEditGate();
    $model = $this->deviceSpecModel();
    $specId = isset($_POST['spec_id']) ? (int)$_POST['spec_id'] : 0;
    $itemId = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
    $action = trim((string)($_POST['action'] ?? 'link'));
    if (!$model) {
      $this->rasdBack('rasd_save_failed', false);
      return;
    }
    if ($action === 'unlink') {
      $ok = method_exists($model, 'unlinkSpecFromRasdItem')
        && $model->unlinkSpecFromRasdItem($specId);
      if ($ok) {
        $this->logSpecAction('update', $specId, t('rasd_title') . ': ' . t('rasd_unlinked'));
      }
      $this->rasdBack($ok ? 'rasd_unlinked' : 'rasd_save_failed', (bool)$ok);
      return;
    }
    $ok = method_exists($model, 'linkSpecToRasdItem')
      && $model->linkSpecToRasdItem($itemId, $specId);
    if ($ok) {
      $this->logSpecAction('update', $specId, t('rasd_title') . ': ' . t('rasd_linked'));
    }
    $this->rasdBack($ok ? 'rasd_linked' : 'rasd_save_failed', (bool)$ok);
  }

  /** إنشاء بند تقرير من نوع نظام وربطه به فوراً (الاسم قابل للتعديل بعدها) */
  public function rasdItemFromSpec()
  {
    $this->rasdEditGate();
    $model = $this->deviceSpecModel();
    $specId = isset($_POST['spec_id']) ? (int)$_POST['spec_id'] : 0;
    $spec = null;
    foreach ($this->loadSpecs('') as $sp) {
      if ((int)($sp->id ?? 0) === $specId) { $spec = $sp; break; }
    }
    if (!$model || $spec === null
        || !method_exists($model, 'saveRasdItem')
        || !method_exists($model, 'linkSpecToRasdItem')) {
      $this->rasdBack('rasd_save_failed', false);
      return;
    }
    $links = method_exists($model, 'rasdLinks') ? $model->rasdLinks() : [];
    if (isset($links[$specId])) {
      // مربوط أصلاً (نقر مزدوج/صفحة قديمة): لا بند مكرر ولا سرقة ربط
      $this->rasdBack('rasd_already_linked', false);
      return;
    }
    $name = $this->rasdDisplayName($spec)['head'];
    $itemId = $model->saveRasdItem(0, '', $name);
    if ($itemId <= 0 || !$model->linkSpecToRasdItem($itemId, $specId)) {
      $this->rasdBack('rasd_save_failed', false);
      return;
    }
    $this->logSpecAction('create', $itemId, t('rasd_title') . ': ' . $name);
    $this->rasdBack('rasd_item_from_spec_done');
  }

  /** قبول جماعي للمطابقات عالية الثقة بعد مراجعة القائمة وتأكيدها */
  public function rasdBulkLink()
  {
    $this->rasdEditGate();
    $model = $this->deviceSpecModel();
    $pairs = is_array($_POST['pairs'] ?? null) ? $_POST['pairs'] : [];
    if (!$model || !method_exists($model, 'linkSpecToRasdItem') || $pairs === []) {
      $this->rasdBack('rasd_save_failed', false);
      return;
    }
    $links = method_exists($model, 'rasdLinks') ? $model->rasdLinks() : [];
    $done = $skipped = 0;
    $usedSpecs = [];
    foreach (array_slice($pairs, 0, 1000) as $pair) {
      $bits = explode(':', (string)$pair);
      $itemId = (int)($bits[0] ?? 0);
      $specId = (int)($bits[1] ?? 0);
      // نوع مربوط أصلاً أو مكرر بالقائمة لا يُنقل بصمت
      if ($itemId <= 0 || $specId <= 0 || isset($links[$specId])
          || isset($usedSpecs[$specId])) {
        $skipped++;
        continue;
      }
      if ($model->linkSpecToRasdItem($itemId, $specId)) {
        $done++;
        $usedSpecs[$specId] = true;
        $links[$specId] = $itemId;
      } else {
        $skipped++;
      }
    }
    if ($done > 0) {
      $this->logSpecAction('update', 0, t('rasd_title') . ': '
        . t('rasd_bulk_done', ['done' => $done, 'skipped' => $skipped]));
    }
    flash('rasd_msg', t('rasd_bulk_done', ['done' => $done, 'skipped' => $skipped]),
      $done > 0 ? 'alert alert-success' : 'alert alert-danger');
    redirect(url('reports/rasd', ['tab' => 'match']));
  }

  /**
   * استيراد بنود التقرير جماعياً: رفع Excel/CSV أو لصق أعمدة نصية
   * (رقم الصنف، اسم العين ومواصفاتها، واختيارياً الرصيد الرسمي
   * والموقع). الخطوة الأولى معاينة فقط (جديد/محدّث/مكرر/مرفوض
   * وسببه) محفوظة بالجلسة، والحفظ بعد تأكيده ذرّياً، وإعادة الرفع
   * تحدّث البند برقم الصنف بدل تكراره. لا ربط تلقائي بالأنواع.
   */
  public function rasdImport()
  {
    $this->rasdEditGate();
    $model = $this->deviceSpecModel();
    if (!$model || !method_exists($model, 'saveRasdItem')) {
      $this->rasdBack('rasd_import_failed', false);
      return;
    }
    $rows = [];
    $paste = trim((string)($_POST['paste'] ?? ''));
    if ($paste !== '') {
      foreach (preg_split('/\r\n|\r|\n/', $paste) ?: [] as $line) {
        if (trim($line) === '') continue;
        $delim = str_contains($line, "\t") ? "\t"
          : (str_contains($line, ';') ? ';' : ',');
        $rows[] = str_getcsv($line, $delim);
      }
    } else {
      $file = $_FILES['rasd_file'] ?? null;
      if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
          || (int)($file['size'] ?? 0) <= 0 || (int)($file['size'] ?? 0) > 10 * 1024 * 1024) {
        $this->rasdBack('rasd_import_failed', false);
        return;
      }
      $tmp = (string)($file['tmp_name'] ?? '');
      $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
      if ($ext === 'csv' || $ext === 'txt') {
        $raw = (string)@file_get_contents($tmp);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
          if (trim($line) === '') continue;
          $delim = str_contains($line, "\t") ? "\t"
            : (str_contains($line, ';') ? ';' : ',');
          $rows[] = str_getcsv($line, $delim);
        }
      } elseif (in_array($ext, ['xlsx', 'xlsm'], true)) {
        if (!class_exists('XlsxReader') && defined('APPROOT')
            && is_file(APPROOT . '/libraries/XlsxReader.php')) {
          require_once APPROOT . '/libraries/XlsxReader.php';
        }
        $rows = class_exists('XlsxReader') ? XlsxReader::readActiveSheet($tmp) : [];
      }
    }
    if ($rows === []) {
      $this->rasdBack('rasd_import_failed', false);
      return;
    }
    // تعيين الأعمدة بمعنى العنوان، وإلا: رقم، اسم، رصيد رسمي، موقع.
    // تقرير الإدارة الأصلي ترويسته فوق الجدول، فالعنوان قد لا يكون
    // بالصف الأول: نبحث عنه بأول عشرة صفوف ونتجاوز ما قبله.
    // عمود غائب بالعنوان = غير موجود بالملف، فلا يمسح قيمة محفوظة.
    $cols = ['number' => 0, 'name' => 1, 'official' => 2, 'location' => 3];
    $start = 0;
    $headerFound = false;
    foreach (array_slice($rows, 0, 10, true) as $rowIdx => $headRow) {
      $head = array_map(fn($c) => mb_strtolower(trim((string)$c)),
        array_values((array)$headRow));
      $found = ['number' => -1, 'name' => -1, 'official' => -1, 'location' => -1];
      foreach ($head as $i => $cell) {
        if (str_contains($cell, 'رقم الصنف') || str_contains($cell, 'item number')
            || str_contains($cell, 'item no')) {
          $found['number'] = $i;
        } elseif (str_contains($cell, 'اسم العين') || str_contains($cell, 'أسماء الأعيان')
            || str_contains($cell, 'اسماء الاعيان') || str_contains($cell, 'item name')
            || $cell === 'name') {
          $found['name'] = $i;
        } elseif (str_contains($cell, 'الرصيد') || str_contains($cell, 'official')
            || str_contains($cell, 'balance')) {
          $found['official'] = $i;
        } elseif (str_contains($cell, 'الموقع') || str_contains($cell, 'location')) {
          $found['location'] = $i;
        }
      }
      if ($found['name'] >= 0 && ($found['number'] >= 0
          || $found['official'] >= 0 || $found['location'] >= 0)) {
        $cols = $found;
        if ($cols['number'] < 0) $cols['number'] = -1;
        $start = $rowIdx + 1;
        $headerFound = true;
        break;
      }
    }
    $existingByNumber = [];
    $existingNames = [];
    foreach (($model->rasdItems() ?: []) as $item) {
      $num = trim((string)($item->item_number ?? ''));
      // قيد MySQL غير حساس لحالة الأحرف، فالمفتاح كذلك
      if ($num !== '') $existingByNumber[mb_strtolower($num)] = (int)$item->id;
      $existingNames[mb_strtolower(trim((string)$item->name))] = (int)$item->id;
    }
    $preview = [];
    $seenNumbers = [];
    $seenNames = [];
    $counts = ['new' => 0, 'update' => 0, 'duplicate' => 0, 'rejected' => 0];
    $dataRows = array_slice($rows, $start);
    $truncated = max(0, count($dataRows) - 5000);
    foreach (array_slice($dataRows, 0, 5000) as $idx => $row) {
      $row = array_values((array)$row);
      $cell = fn(int $col) => $col >= 0 ? trim((string)($row[$col] ?? '')) : '';
      $number = $cell($cols['number']);
      $name = $cell($cols['name']);
      if (preg_match('/^(\d+)\.0+$/', $number, $m)) $number = $m[1];
      $entry = ['line' => $start + $idx + 1, 'id' => 0, 'item_number' => $number,
                'name' => $name, 'status' => 'new', 'reason' => ''];
      // الحاضر فقط يدخل الحفظ: بلا عنوان، صف من عمودين لا يمسح
      // رصيداً/موقعاً محفوظين، وعمود ثالث وحده رصيد كما بالترتيب المعلن
      if ($cols['official'] >= 0 && ($headerFound || count($row) > $cols['official'])) {
        $officialRaw = $cell($cols['official']);
        $official = null;
        if ($officialRaw !== '') {
          $clean = str_replace([',', ' '], '', $officialRaw);
          $official = is_numeric($clean) ? max(0, (int)round((float)$clean)) : null;
        }
        $entry['official_balance'] = $official;
      }
      if ($cols['location'] >= 0 && ($headerFound || count($row) > $cols['location'])) {
        $entry['location'] = $cell($cols['location']);
      }
      $numberKey = mb_strtolower($number);
      if ($name === '' || preg_match('/^\d+$/', $name)) {
        $entry['status'] = 'rejected';
        $entry['reason'] = t('rasd_import_reason_no_name');
      } elseif ($number !== '' && isset($seenNumbers[$numberKey])) {
        $entry['status'] = 'duplicate';
        $entry['reason'] = t('rasd_import_reason_dup_number');
      } elseif ($number === '' && isset($seenNames[mb_strtolower($name)])) {
        $entry['status'] = 'duplicate';
        $entry['reason'] = t('rasd_import_reason_dup_name');
      } elseif ($number !== '' && isset($existingByNumber[$numberKey])) {
        $entry['status'] = 'update';
        $entry['id'] = $existingByNumber[$numberKey];
      } elseif ($number === '' && isset($existingNames[mb_strtolower($name)])) {
        $entry['status'] = 'duplicate';
        $entry['reason'] = t('rasd_import_reason_exists_no_number');
      }
      if ($number !== '') $seenNumbers[$numberKey] = true;
      $seenNames[mb_strtolower($name)] = true;
      $counts[$entry['status']]++;
      $preview[] = $entry;
    }
    $_SESSION['rasd_import_preview'] = [
      'rows' => $preview, 'counts' => $counts, 'at' => time(),
      'truncated' => $truncated,
    ];
    redirect(url('reports/rasd', ['tab' => 'match', 'import' => 'preview']));
  }

  /** تأكيد حفظ معاينة الاستيراد ذرّياً (جديد + محدّث فقط) */
  public function rasdImportConfirm()
  {
    $this->rasdEditGate();
    $model = $this->deviceSpecModel();
    $preview = $_SESSION['rasd_import_preview'] ?? null;
    unset($_SESSION['rasd_import_preview']);
    if (!$model || !method_exists($model, 'importRasdItems')
        || !is_array($preview) || empty($preview['rows'])) {
      $this->rasdBack('rasd_import_failed', false);
      return;
    }
    if (trim((string)($_POST['action'] ?? '')) === 'cancel') {
      $this->rasdBack('rasd_import_cancelled');
      return;
    }
    if (time() - (int)($preview['at'] ?? 0) > 7200) {
      // معاينة قديمة قد لا تعكس البنود الحالية: أعد الرفع
      $this->rasdBack('rasd_import_stale', false);
      return;
    }
    $save = array_values(array_filter((array)$preview['rows'],
      fn($r) => in_array($r['status'] ?? '', ['new', 'update'], true)));
    $result = $model->importRasdItems($save);
    if (($result['created'] + $result['updated']) === 0 && $save !== []) {
      $this->rasdBack('rasd_import_failed', false);
      return;
    }
    $this->logSpecAction('update', 0, t('rasd_title') . ': '
      . t('rasd_import_done', ['created' => $result['created'],
        'updated' => $result['updated'], 'skipped' => 0]));
    flash('rasd_msg', t('rasd_import_done', [
      'created' => $result['created'], 'updated' => $result['updated'],
      'skipped' => (int)($preview['counts']['duplicate'] ?? 0)
        + (int)($preview['counts']['rejected'] ?? 0),
    ]));
    redirect(url('reports/rasd', ['tab' => 'match']));
  }

  /** قلب توزيع الأنواع إلى مقرات ← أماكن ← أنواع، مع خصم التكرار المؤكد */
  private function buildVisualMap(array $specs, array $built): array
  {
    $model = $this->deviceSpecModel();
    $tierOf = [];
    $nameOf = [];
    foreach ($specs as $sp) {
      $sid = (int)($sp->id ?? 0);
      $nameOf[$sid] = (string)($sp->name ?? '');
      $tierOf[$sid] = ($model && method_exists($model, 'tierFor'))
        ? (string)($model->tierFor($sp)['tier'] ?? 'unknown') : 'unknown';
    }

    $campuses = [];
    $campusRef = function (string $name) use (&$campuses): string {
      $key = mb_strtolower(trim($name));
      if (!isset($campuses[$key])) {
        $campuses[$key] = [
          'key' => $key, 'name' => trim($name),
          'labs' => 0, 'classrooms' => 0, 'places' => 0, 'assets' => 0,
          'raw' => 0, 'deduct' => 0, 'old' => 0, 'old_deduct' => 0,
          'types' => [], 'lab_places' => [], 'room_places' => [], 'place_places' => [],
          'lab_place_ids' => [], 'room_place_ids' => [], 'place_place_ids' => [],
          'asset_rows' => [], 'hidden' => 0,
        ];
      }
      return $key;
    };
    $placeRef = function (array &$places, int $id, string $name, string $building = ''): int {
      if (!isset($places[$id])) {
        $places[$id] = [
          'id' => $id, 'name' => $name, 'building' => $building,
          'total' => 0, 'deduct' => 0, 'old' => 0, 'old_deduct' => 0,
          'types' => [],
        ];
      }
      return $id;
    };
    $addType = function (array &$place, int $sid, int $devices) use ($nameOf, $tierOf) {
      if (!isset($place['types'][$sid])) {
        $place['types'][$sid] = [
          'id' => $sid, 'name' => $nameOf[$sid] ?? '',
          'tier' => $tierOf[$sid] ?? 'unknown', 'devices' => 0, 'deduct' => 0,
        ];
      }
      $place['types'][$sid]['devices'] += $devices;
    };

    // الأرقام هنا صافية أصلاً: buildDistribution خصم المكرر مرة وحدة،
    // فما نخصم مرة ثانية بالخريطة.
    $duplicates = [];
    $deductTotal = 0;
    $hiddenTotal = 0;

    foreach (($built['by_spec'] ?? []) as $sid => $dist) {
      $sid = (int)$sid;
      $isOld = ($tierOf[$sid] ?? '') === 'old';
      foreach (($dist['campuses'] ?? []) as $c) {
        $key = $campusRef((string)($c['name'] ?? ''));
        $campuses[$key]['labs'] += (int)$c['labs'];
        $campuses[$key]['classrooms'] += (int)$c['classrooms'];
        $campuses[$key]['places'] += (int)($c['places'] ?? 0);
        $campuses[$key]['assets'] += (int)$c['assets'];
        $campuses[$key]['raw'] += (int)$c['total'];
        if ($isOld) $campuses[$key]['old'] += (int)$c['total'];
        if ((int)$c['total'] > 0) $campuses[$key]['types'][$sid] = true;
        foreach (array_keys((array)($c['lab_place_ids'] ?? [])) as $placeId) {
          $campuses[$key]['lab_place_ids'][(int)$placeId] = true;
        }
        foreach (array_keys((array)($c['room_place_ids'] ?? [])) as $placeId) {
          $campuses[$key]['room_place_ids'][(int)$placeId] = true;
        }
        foreach (array_keys((array)($c['place_place_ids'] ?? [])) as $placeId) {
          $campuses[$key]['place_place_ids'][(int)$placeId] = true;
        }

        foreach (($c['lab_rows'] ?? []) as $lab) {
          $pid = $placeRef($campuses[$key]['lab_places'], (int)$lab['id'], (string)$lab['name']);
          $campuses[$key]['lab_places'][$pid]['total'] += (int)$lab['devices'];
          if ($isOld) $campuses[$key]['lab_places'][$pid]['old'] += (int)$lab['devices'];
          $addType($campuses[$key]['lab_places'][$pid], $sid, (int)$lab['devices']);
        }
        foreach (($c['room_rows'] ?? []) as $room) {
          $roomType = (string)($room['place_type'] ?? 'classroom');
          $listKey = in_array($roomType, ['warehouse', 'office'], true) ? 'place_places' : 'room_places';
          $pid = $placeRef($campuses[$key][$listKey], (int)$room['id'],
            (string)$room['name'], (string)($room['building'] ?? ''));
          $campuses[$key][$listKey][$pid]['place_type'] = $roomType;
          $campuses[$key][$listKey][$pid]['total'] += (int)$room['devices'];
          if ($isOld) $campuses[$key][$listKey][$pid]['old'] += (int)$room['devices'];
          $addType($campuses[$key][$listKey][$pid], $sid, (int)$room['devices']);
        }
        foreach (($c['asset_rows'] ?? []) as $asset) {
          $asset['spec_id'] = $sid;
          $asset['spec_name'] = $nameOf[$sid] ?? '';
          $asset['tier'] = $tierOf[$sid] ?? 'unknown';
          $campuses[$key]['asset_rows'][] = $asset;
        }
      }
      $deductTotal += (int)($dist['duplicate_deduct'] ?? 0);
      foreach (($dist['duplicates'] ?? []) as $dup) {
        $anyVisible = false;
        foreach (($dup['sources'] ?? []) as $src) {
          if (!empty($src['visible'])) { $anyVisible = true; break; }
        }
        if ($anyVisible) $duplicates[] = $dup;
      }
    }

    // احتمال تكرار عهدة/معمل: أصل موقعه معمل فيه مجموعات من نفس النوع
    $possibleDuplicates = [];
    foreach ($campuses as $campus) {
      foreach ($campus['asset_rows'] as $asset) {
        $loc = trim((string)($asset['location'] ?? ''));
        if ($loc === '') continue;
        foreach ($campus['lab_places'] as $lab) {
          $labName = trim((string)$lab['name']);
          if ($labName === '' || !isset($lab['types'][(int)$asset['spec_id']])) continue;
          if ($this->distributionLocationMatchesPlace($loc, $labName)) {
            $possibleDuplicates[] = [
              'tag' => (string)(($asset['tag'] ?? '') !== '' ? $asset['tag'] : ('#' . (int)$asset['id'])),
              'serial' => (string)($asset['serial'] ?? ''),
              'spec_name' => (string)$asset['spec_name'],
              'lab' => $labName,
              'campus' => (string)$campus['name'],
            ];
            break;
          }
        }
        if (count($possibleDuplicates) >= 20) break 2;
      }
    }

    $rawTotal = 0;
    $oldTotal = 0;
    foreach ($campuses as &$campus) {
      $campus['total'] = max(0, $campus['raw']);
      $campus['old'] = max(0, $campus['old']);
      $campus['old_pct'] = $campus['total'] > 0
        ? (int)round($campus['old'] * 100 / $campus['total']) : 0;
      $campus['types_count'] = count($campus['types']);
      foreach (['lab_places', 'room_places'] as $placeKey) {
        foreach ($campus[$placeKey] as &$place) {
          $place['total'] = max(0, $place['total']);
          $place['old'] = max(0, $place['old']);
          $place['old_pct'] = $place['total'] > 0
            ? (int)round($place['old'] * 100 / $place['total']) : 0;
          $types = array_values($place['types']);
          foreach ($types as &$tp) {
            $tp['devices'] = max(0, $tp['devices']);
          }
          unset($tp);
          usort($types, fn($a, $b) => ($b['devices'] <=> $a['devices'])
            ?: strnatcasecmp($a['name'], $b['name']));
          $place['types'] = $types;
        }
        unset($place);
        $places = array_values($campus[$placeKey]);
        usort($places, fn($a, $b) => ($b['total'] <=> $a['total'])
          ?: strnatcasecmp($a['name'], $b['name']));
        $campus[$placeKey] = $places;
      }
      // اللي يشوفه المستخدم + اللي ما يقدر يشوف تفاصيله = مجموع المقر
      $visibleDetail = 0;
      foreach (['lab_places', 'room_places'] as $placeKey) {
        foreach ($campus[$placeKey] as $place) $visibleDetail += (int)$place['total'];
      }
      foreach ($campus['asset_rows'] as $assetRow) {
        if (empty($assetRow['is_duplicate_deducted'])) $visibleDetail++;
      }
      $campus['visible_detail'] = $visibleDetail;
      $campus['hidden_detail'] = max(0, (int)$campus['total'] - $visibleDetail);
      $hiddenTotal += $campus['hidden_detail'];
      $rawTotal += $campus['raw'];
      $oldTotal += $campus['old'];
    }
    unset($campus);

    $campusList = array_values($campuses);
    usort($campusList, function ($a, $b) {
      $aEmpty = ($a['name'] === '') ? 1 : 0;
      $bEmpty = ($b['name'] === '') ? 1 : 0;
      return ($aEmpty <=> $bEmpty) ?: (($b['total'] <=> $a['total'])
        ?: strnatcasecmp($a['name'], $b['name']));
    });
    $netTotal = max(0, $rawTotal);

    return [
      'campuses' => $campusList,
      'raw_total' => $rawTotal + $deductTotal,
      'deduct_total' => $deductTotal,
      'net_total' => $netTotal,
      'old_total' => $oldTotal,
      'old_pct' => $netTotal > 0 ? (int)round($oldTotal * 100 / $netTotal) : 0,
      'types_count' => count($specs),
      'hidden_total' => $hiddenTotal,
      'duplicates' => $duplicates,
      'possible_duplicates' => $possibleDuplicates,
    ];
  }

  /** طباعة رسمية لتوزيع نوع واحد، أو لكل الأنواع بدون id */
  public function specDistributionPrint()
  {
    requireCan('device_types.view', 'dashboard/index');
    // الطباعة تعرض نفس بيانات التصدير، فتشترط صلاحية التصدير نفسها
    requireCan('reports.export', 'assets/index', ['view' => 'catalog']);
    $this->syncSpecCatalog();
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $all = $this->loadSpecs('');
    if ($id > 0) {
      $all = array_values(array_filter($all, fn($sp) => (int)($sp->id ?? 0) === $id));
      if ($all === []) {
        flash('asset_msg', t('specs_not_found'), 'alert alert-danger');
        redirect(url('assets/index', ['view' => 'catalog']));
        return;
      }
    }
    $built = $this->buildDistribution($all, $id > 0 ? $id : null);
    $this->view('assets/spec_distribution_print', [
      'specs' => $all,
      'by_spec' => $built['by_spec'],
      'overview' => $built['overview'],
      'single_id' => $id,
      'alert_text' => fn(array $a): string => $this->distributionAlertText($a),
    ]);
  }

  /** أوراق Excel لتوزيع الأنواع: ملخص + مقرات + أماكن بالتفصيل */
  private function distributionExportSheets(array $specs, array $built): array
  {
    $model = $this->deviceSpecModel();
    $summary = [[
      t('specs_name'), t('specs_brand'), t('specs_tier'), t('dist_total_devices'),
      t('dist_in_labs'), t('dist_in_classrooms'), t('dist_in_assets'),
      t('dist_labs_places'), t('dist_rooms_places'),
      t('dist_top_campus'), t('dist_share'), t('vmap_deducted_col'), t('dist_alerts'),
    ]];
    $campusRows = [[
      t('specs_name'), t('specs_filter_campus_label'),
      t('dist_in_labs'), t('dist_in_classrooms'), t('dist_in_assets'),
      t('dist_total_devices'), t('dist_share'),
    ]];
    $placeRows = [[
      t('specs_name'), t('specs_filter_campus_label'), t('dist_place_kind'),
      t('dist_place_name'), t('dist_count'), t('dist_detail'),
    ]];
    foreach ($specs as $sp) {
      $sid = (int)($sp->id ?? 0);
      $dist = $built['by_spec'][$sid] ?? null;
      if ($dist === null) continue;
      $tier = ($model && method_exists($model, 'tierFor'))
        ? (string)($model->tierFor($sp)['tier'] ?? 'unknown') : 'unknown';
      $alertTexts = array_filter(array_map(
        fn($a) => $this->distributionAlertText($a), $dist['alerts']));
      $summary[] = [
        (string)($sp->name ?? ''), (string)($sp->brand ?? ''),
        t('specs_tier_' . $tier),
        $dist['totals']['total'], $dist['totals']['labs'],
        $dist['totals']['classrooms'], $dist['totals']['assets'],
        $dist['totals']['labs_places'], $dist['totals']['rooms_places'],
        (string)($dist['top_campus']['name'] ?? ''),
        isset($dist['top_campus']['share']) ? $dist['top_campus']['share'] . '%' : '',
        (int)($dist['duplicate_deduct'] ?? 0),
        implode('؛ ', $alertTexts),
      ];
      foreach ($dist['campuses'] as $c) {
        $campusName = $c['name'] !== '' ? $c['name'] : t('dist_no_campus');
        $campusRows[] = [
          (string)($sp->name ?? ''), $campusName,
          $c['labs'], $c['classrooms'], $c['assets'], $c['total'],
          $c['share'] . '%',
        ];
        foreach ($c['lab_rows'] as $lab) {
          $placeRows[] = [
            (string)($sp->name ?? ''), $campusName, t('dist_kind_lab'),
            $lab['name'], $lab['devices'],
            t('dist_groups_count', ['count' => $lab['groups']]),
          ];
        }
        foreach ($c['room_rows'] as $room) {
          $itemBits = [];
          foreach ($room['items'] as $item) {
            $label = class_exists('Classroom')
              ? Classroom::itemTypeLabel((string)$item['item_type'])
              : (string)$item['item_type'];
            $itemBits[] = $label . ' ×' . $item['quantity']
              . ($item['serial'] !== '' ? ' (' . $item['serial'] . ')' : '')
              . (!empty($item['duplicate_deduct'])
                ? ' — ' . t('vmap_asset_duplicate_badge') : '');
          }
          $placeRows[] = [
            (string)($sp->name ?? ''), $campusName, t('dist_kind_classroom'),
            ($room['building'] !== '' ? $room['building'] . ' — ' : '') . $room['name'],
            $room['devices'], implode('؛ ', $itemBits),
          ];
        }
        foreach ($c['asset_rows'] as $asset) {
          $detail = array_filter([
            $asset['serial'] !== '' ? 'SN: ' . $asset['serial'] : '',
            $asset['location'], $asset['assigned'], $asset['status'],
            !empty($asset['has_override']) ? t('dist_override_flag') : '',
            !empty($asset['is_duplicate_deducted']) ? t('vmap_asset_duplicate_badge') : '',
          ]);
          $placeRows[] = [
            (string)($sp->name ?? ''), $campusName, t('dist_kind_asset'),
            $asset['tag'] !== '' ? $asset['tag'] : ('#' . $asset['id']),
            // المكرر المخصوم عدده صفر حتى يجمع عمود العدد للمجموع الصافي
            !empty($asset['is_duplicate_deducted']) ? 0 : 1, implode(' · ', $detail),
          ];
        }
      }
      if (($dist['hidden']['total'] ?? 0) > 0) {
        $placeRows[] = [
          (string)($sp->name ?? ''), '', t('dist_outside_scope'),
          '', $dist['hidden']['total'], t('dist_outside_scope_hint'),
        ];
      }
    }
    return [
      ['name' => t('specs_export_summary'), 'rows' => $summary,
       'widths' => [34, 14, 12, 13, 13, 13, 13, 11, 11, 24, 10, 14, 44], 'filter' => true],
      ['name' => t('dist_sheet_campuses'), 'rows' => $campusRows,
       'widths' => [34, 28, 13, 13, 13, 13, 10], 'filter' => true],
      ['name' => t('dist_sheet_places'), 'rows' => $placeRows,
       'widths' => [34, 28, 14, 30, 10, 50], 'filter' => true],
    ];
  }

  /** تصدير توزيع نوع واحد (id) أو كل الأنواع إلى Excel */
  public function specDistributionExport()
  {
    requireCan('device_types.view', 'dashboard/index');
    requireCan('reports.export', 'assets/index', ['view' => 'catalog']);
    $this->syncSpecCatalog();
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $specs = $this->loadSpecs('');
    if ($id > 0) {
      $specs = array_values(array_filter($specs, fn($sp) => (int)($sp->id ?? 0) === $id));
      if ($specs === []) {
        flash('asset_msg', t('specs_not_found'), 'alert alert-danger');
        redirect(url('assets/index', ['view' => 'catalog']));
        return;
      }
    }
    $built = $this->buildDistribution($specs, $id > 0 ? $id : null);
    $sheets = $this->distributionExportSheets($specs, $built);
    $stamp = date('Y-m-d_His');
    $base = 'spec_distribution' . ($id > 0 ? '_' . $id : '_all') . '_' . $stamp;

    $xlsx = ExcelExport::build($sheets, true);
    if (class_exists('ActionLog')) {
      try {
        ActionLog::record([
          'module' => 'assets',
          'action_type' => 'export',
          'item_id' => $id,
          'item_name' => $id > 0 ? (string)($specs[0]->name ?? '') : t('dist_title'),
          'note' => t('dist_export_log', [
            'count' => count($specs),
            'format' => $xlsx !== null ? 'XLSX' : 'CSV',
          ]),
        ]);
      } catch (Throwable $e) {
      }
    }
    // CSV احتياطي عند غياب zip: ورقة المقرات (أوضح ورقة منفردة)
    ExcelExport::send($xlsx, $sheets, $base, (array)($sheets[1]['rows'] ?? []));
  }

  /** طباعة كتالوج المواصفات بفلاتره الحالية — صفحة رسمية مستقلة */
  public function specPrint()
  {
    requireCan('device_types.view', 'dashboard/index');
    // الطباعة تعرض نفس بيانات التصدير، فتشترط صلاحية التصدير نفسها
    requireCan('reports.export', 'assets/index', ['view' => 'catalog']);
    $this->syncSpecCatalog();
    $filters = $this->catalogFiltersFromRequest();
    $allSpecs = $this->loadSpecs('');
    if (($filters['alert'] ?? '') !== '') $this->attachDistributionAlerts($allSpecs);
    $specs = $this->filterSpecs($allSpecs, $filters);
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
    requireCan('reports.export', 'assets/index', ['view' => 'catalog']);
    $this->syncSpecCatalog();
    $filters = $this->catalogFiltersFromRequest();
    $allSpecs = $this->loadSpecs('');
    if (($filters['alert'] ?? '') !== '') $this->attachDistributionAlerts($allSpecs);
    $specs = $this->filterSpecs($allSpecs, $filters);
    $model = $this->deviceSpecModel();

    $sheets = $this->catalogExportSheets($specs, $model, $filters);
    $stamp = date('Y-m-d_His');

    $xlsx = ExcelExport::build($sheets, true);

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

    // CSV لا يدعم الأوراق: أعمدة الحصر نفسها + عمود المقر أخيراً
    ExcelExport::send(
      $xlsx, $sheets, 'specs_catalog_' . $stamp, $this->catalogExportCsvRows($sheets)
    );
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
        ? ($labModel->getAllGroupsWithLab(
            method_exists($labModel, 'allowedLocationIdsForCurrentUser')
              ? $labModel->allowedLocationIdsForCurrentUser() : null) ?: [])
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

    // عناصر الحصر: مجموعات المعامل المرتبطة بالأنواع المفلترة.
    // تفاصيل المعامل بصلاحية labs.view؛ بدونها الملخص بالأرقام بس.
    $items = [];
    $usedSpecIds = [];
    $labGroups = (!function_exists('can') || can('labs.view'))
      ? $this->labGroupsForExport() : [];
    foreach ($labGroups as $g) {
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
      t('dist_total_devices'), t('vmap_deducted_col'),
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
        $tiers['modern'], $tiers['mid'], $tiers['old'], $tiers['unknown'], '', '',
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
    $netTotal = 0;
    $duplicateTotal = 0;
    foreach ($specs as $sp) {
      $netTotal += max(0, (int)($sp->devices_count ?? 0))
        + max(0, (int)($sp->classroom_devices ?? 0))
        + max(0, (int)($sp->place_devices ?? 0))
        + max(0, (int)($sp->assets_count ?? 0));
      $duplicateTotal += max(0, (int)($sp->duplicate_deduct ?? 0));
    }
    $summaryRows[] = [
      t('specs_export_total'), count($specs), $totals['groups'], $totals['devices'],
      $totalTiers['modern'], $totalTiers['mid'],
      $totalTiers['old'], $totalTiers['unknown'],
      $netTotal, $duplicateTotal,
    ];

    // ملاحظة بلغة بسيطة: النوع الواحد قد يظهر بأكثر من مقر، فمجموع
    // عمود الأنواع بالمقرات أكبر من إجمالي الأنواع المميزة، بينما
    // أعمدة المجموعات والأجهزة تجمع للإجمالي، والمجموع الصافي يشمل
    // المعامل والقاعات والأصول بعد خصم المكرر
    $summaryRows[] = [t('specs_export_summary_note')];
    $sheets = [[
      'name'   => t('specs_export_summary'),
      'rows'   => $summaryRows,
      'widths' => [34, 16, 16, 16, 12, 12, 12, 14, 16, 18],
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
      : ['ح', 'معمل', 'نوع الجهاز', 'المعالج', 'بطاقة الرسوميات', 'الذاكرة العشوائية', 'التخزين',
         'مزود الطاقة', 'النظام', 'الإنترنت', 'عدد الأجهزة', 'نوع الشاشة',
         'عدد الشاشات', 'التطوير', 'نظام ويندوز', 'البرامج والتحديثات'];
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
    requireCan($id > 0 ? 'device_types.edit' : 'device_types.create', 'assets/index', ['view' => 'catalog']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('assets/index', ['view' => 'catalog']));
      return;
    }
    verify_csrf(url('assets/index', ['view' => 'catalog']));

    $fields = ['name', 'brand', 'type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network', 'notes'];
    $specData = [];
    foreach ($fields as $f) {
      $specData[$f] = trim((string)($_POST[$f] ?? ''));
    }

    if ($specData['name'] === '') {
      flash('asset_msg', t('specs_name_required'), 'alert alert-danger');
      redirect(url('assets/index', ['view' => 'catalog']));
      return;
    }

    $specModel = $this->deviceSpecModel();
    if (!$specModel) {
      flash('asset_msg', t('specs_unavailable'), 'alert alert-danger');
      redirect(url('assets/index', ['view' => 'catalog']));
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

    redirect(url('assets/index', ['view' => 'catalog']));
  }

  public function specDelete()
  {
    requireCan('device_types.delete', 'assets/index', ['view' => 'catalog']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('assets/index', ['view' => 'catalog']));
      return;
    }
    verify_csrf(url('assets/index', ['view' => 'catalog']));

    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $specModel = $this->deviceSpecModel();
    if ($id <= 0 || !$specModel) {
      flash('asset_msg', t('specs_not_found'), 'alert alert-danger');
      redirect(url('assets/index', ['view' => 'catalog']));
      return;
    }

    try {
      $existing = method_exists($specModel, 'getById') ? $specModel->getById($id) : null;
      $name = is_object($existing) ? (string)($existing->name ?? '') : (string)($existing['name'] ?? '');
      $usage = method_exists($specModel, 'usageCounts') ? $specModel->usageCounts($id) : [];
      if ((int)($usage['groups'] ?? 0) > 0) {
        // النوع مشتق من مجموعات المعامل: حذفه يعيده الـbackfill فوراً
        flash('asset_msg', t('specs_delete_in_labs'), 'alert alert-warning');
      } elseif ((int)($usage['place_devices'] ?? 0) > 0 || (int)($usage['places'] ?? 0) > 0) {
        flash('asset_msg', t('specs_delete_in_places'), 'alert alert-warning');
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

    redirect(url('assets/index', ['view' => 'catalog']));
  }

  /** دمج بطاقات كتالوج متشابهة (أو مختارة يدوياً) في بطاقة باقية */
  public function specMerge()
  {
    requireCan('device_types.edit', 'assets/index', ['view' => 'catalog']);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('assets/index', ['view' => 'catalog']));
      return;
    }
    verify_csrf(url('assets/index', ['view' => 'catalog']));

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
      redirect(url('assets/index', ['view' => 'catalog']));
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
    redirect(url('assets/index', ['view' => 'catalog']));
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
    // ولا أثناء معاينة حساب موظف (وضع القراءة بس)
    if (!empty($_SESSION['impersonator'])) {
      return;
    }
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
      return "تم حفظ التعديل دون تغييرات واضحة";
    }
    return implode(" | ", $changes);
  }

  public function exportCsv()
  {
    requireCan('assets.view', 'dashboard/index');
    requireCan('reports.export', 'assets/index');

    $locationId      = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;
    $includeChildren = !empty($_GET['include_children']) ? 1 : 0;

    $status = trim((string)($_GET['status'] ?? ''));
    $type   = trim((string)($_GET['type'] ?? ''));
    $filters = [
      'location_id'      => $locationId,
      'q'                => trim((string)($_GET['q'] ?? '')),
      'status'           => $status,
      'type'             => $type,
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

    // نفس فلترة القائمة بالضبط: الحالة والنوع
    if ($status !== '') {
      $assets = array_values(array_filter($assets, fn($a) => ($a->status ?? '') === $status));
    }
    if ($type !== '') {
      $assets = array_values(array_filter($assets, fn($a) => ($a->type ?? '') === $type));
    }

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

    // تصدير شامل يقبل إعادة الاستيراد (roundtrip): كل حقول الجهاز،
    // وعمودا ID والأيام المتبقية للعرض فقط ويتجاهلهما الاستيراد.
    $fmtDate = function ($v) {
      $d = substr(trim((string)($v ?? '')), 0, 10);
      return ($d === '' || $d === '0000-00-00') ? '' : $d;
    };
    // مواصفة الجهاز نفسه أولاً، وإلا مواصفة نوع الجهاز المرتبط (spec_*)
    $specVal = function ($a, $field) {
      $own = trim((string)($a->$field ?? ''));
      return $own !== '' ? $own : trim((string)($a->{'spec_' . $field} ?? ''));
    };

    $rows = [[
      t('assets_export_id'), t('assets_export_tag'), t('assets_col_type'),
      t('assets_export_spec_name'),
      t('assets_export_brand'), t('assets_export_model'), t('assets_export_serial'),
      t('assets_export_mac'), t('assets_export_host'),
      t('assets_col_status'), t('assets_col_location'),
      t('assets_export_custody'),
      t('assets_export_purchase'), t('assets_export_warranty_end'),
      t('assets_export_days_left'),
      t('assets_export_cpu'), t('assets_export_gpu'), t('assets_export_ram'),
      t('assets_export_storage'), t('assets_export_psu'), t('assets_export_os'),
      t('assets_export_network'),
      t('assets_export_notes'),
    ]];
    foreach ($assets as $a) {
      $days = $calcDays($a->warranty_expiry ?? null);
      // العهدة: الإيميل أولاً (يطابقه الاستيراد بدقة)، وإلا الاسم
      $custody = trim((string)($a->assigned_email ?? ''));
      if ($custody === '') {
        $custody = trim((string)($a->assigned_name ?? ''));
      }
      $rows[] = [
        (int)($a->id ?? 0),
        (string)($a->asset_tag ?? ''),
        (string)($a->type ?? ''),
        (string)($a->spec_name ?? ''),
        (string)($a->brand ?? ''),
        (string)($a->model ?? ''),
        (string)($a->serial_no ?? ''),
        (string)($a->mac_address ?? ''),
        (string)($a->host_name ?? ''),
        (string)($a->status ?? ''),
        (string)($a->location_name ?? ''),
        $custody,
        $fmtDate($a->purchase_date ?? null),
        $fmtDate($a->warranty_expiry ?? null),
        $days === null ? '' : $days,
        $specVal($a, 'cpu'),
        $specVal($a, 'gpu'),
        $specVal($a, 'ram'),
        $specVal($a, 'storage'),
        $specVal($a, 'psu'),
        $specVal($a, 'os'),
        $specVal($a, 'network'),
        (string)($a->notes ?? ''),
      ];
    }
    $sheets = [[
      'name'   => t('assets_export_sheet'),
      'rows'   => $rows,
      'widths' => [8, 16, 14, 28, 16, 20, 20, 19, 20, 14, 28, 30, 14, 16, 12, 24, 24, 14, 20, 16, 20, 20, 34],
    ]];
    $rtl  = !function_exists('currentLang') || currentLang() === 'ar';
    $xlsx = ExcelExport::build($sheets, $rtl);
    if (class_exists('ActionLog')) {
      try {
        ActionLog::record([
          'module'      => 'assets',
          'action_type' => 'export',
          'item_id'     => 0,
          'item_name'   => t('assets_export_sheet'),
          'note'        => t('assets_export_log', [
            'format' => $xlsx !== null ? 'XLSX' : 'CSV',
            'count'  => count($assets),
          ]),
        ]);
      } catch (Throwable $e) {
      }
    }
    ExcelExport::send($xlsx, $sheets, 'assets_' . date('Y-m-d_His'), $rows);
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