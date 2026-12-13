<?php

if (!class_exists('License') && defined('APPROOT') && is_file(APPROOT . '/models/License.php')) {
    require_once APPROOT . '/models/License.php';
}
if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}

class LicensesController extends Controller
{
    private $licenseModel;
    private $assetModel;

    public function __construct()
    {
        if (function_exists('requireCan')) {
            requireCan('licenses.view', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('licenses.view', 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        }

        $this->licenseModel = new License();
        $this->assetModel   = $this->model('Asset');
    }

    /**
     * التحقق من أن الجهاز يقع ضمن نطاق المواقع المصرح بها للمستخدم الحالي
     */
    private function isAssetInScope($asset): bool
    {
        if (!$asset) {
            return false;
        }
        if (function_exists('isSuperAdmin') && isSuperAdmin()) {
            return true;
        }
        if (function_exists('canAccessAssetRow')) {
            return canAccessAssetRow($asset);
        }

        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowedLocs === null) {
            return true;
        }

        $uid        = (int)($_SESSION['user_id'] ?? 0);
        $assignedTo = (int)(is_object($asset) ? ($asset->assigned_to ?? 0) : ($asset['assigned_to'] ?? 0));
        $locId      = (int)(is_object($asset) ? ($asset->location_id ?? 0) : ($asset['location_id'] ?? 0));

        if ($uid > 0 && $assignedTo === $uid) {
            return true;
        }
        if (!empty($allowedLocs) && $locId > 0 && in_array($locId, array_map('intval', $allowedLocs), true)) {
            return true;
        }
        return false;
    }

    public function index()
    {
        $q      = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));

        $licenses = $this->licenseModel->getAll($q, $status);

        $totalSeats = 0;
        $usedSeats  = 0;
        $expiring   = 0;

        foreach ($licenses as $l) {
            $totalSeats += (int)($l->total_seats ?? 0);
            $usedSeats  += (int)($l->used_seats ?? 0);
            if ($l->days_left !== null && (int)$l->days_left <= 30) {
                $expiring++;
            }
        }

        $this->view('licenses/index', [
            'licenses'    => $licenses,
            'q'           => $q,
            'status'      => $status,
            'total_seats' => $totalSeats,
            'used_seats'  => $usedSeats,
            'expiring'    => $expiring,
        ]);
    }

    public function add()
    {
        if (function_exists('requireCan')) {
            requireCan('licenses.create', 'licenses/index');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (function_exists('verify_csrf')) {
                verify_csrf('index.php?page=licenses/index');
            }

            $data = [
                'name'          => trim((string)($_POST['name'] ?? '')),
                'vendor'        => trim((string)($_POST['vendor'] ?? '')),
                'license_key'   => trim((string)($_POST['license_key'] ?? '')),
                'total_seats'   => max(1, (int)($_POST['total_seats'] ?? 1)),
                'purchase_date' => trim((string)($_POST['purchase_date'] ?? '')),
                'expiry_date'   => trim((string)($_POST['expiry_date'] ?? '')),
                'notes'         => trim((string)($_POST['notes'] ?? '')),
                'created_by'    => (int)($_SESSION['user_id'] ?? 0),
            ];

            if ($data['name'] === '') {
                flash('license_msg', 'الرجاء إدخال اسم البرنامج أو الترخيص', 'alert alert-danger');
                $this->view('licenses/form', ['mode' => 'add', 'license' => (object)$data]);
                return;
            }

            $newId = $this->licenseModel->add($data);
            if ($newId > 0) {
                if (class_exists('ActionLog')) {
                    ActionLog::record([
                        'module'      => 'assets',
                        'action_type' => 'create',
                        'item_id'     => $newId,
                        'item_name'   => 'ترخيص: ' . $data['name'],
                        'note'        => "إضافة ترخيص برنامج بعدد ({$data['total_seats']}) مقعد" . ($data['expiry_date'] ? " — ينتهي {$data['expiry_date']}" : ''),
                    ]);
                }
                flash('license_msg', 'تم إضافة الترخيص بنجاح');
                redirect('index.php?page=licenses/show&id=' . $newId);
                return;
            }

            flash('license_msg', 'حدث خطأ أثناء حفظ الترخيص', 'alert alert-danger');
        }

        $this->view('licenses/form', [
            'mode'    => 'add',
            'license' => null,
        ]);
    }

    public function edit($id = null)
    {
        if (function_exists('requireCan')) {
            requireCan('licenses.edit', 'licenses/index');
        }

        $id = (int)($id ?? $_GET['id'] ?? 0);
        $license = $this->licenseModel->getById($id);
        if (!$license) {
            flash('license_msg', 'الترخيص غير موجود', 'alert alert-danger');
            redirect('index.php?page=licenses/index');
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (function_exists('verify_csrf')) {
                verify_csrf('index.php?page=licenses/index');
            }

            $data = [
                'name'          => trim((string)($_POST['name'] ?? '')),
                'vendor'        => trim((string)($_POST['vendor'] ?? '')),
                'license_key'   => trim((string)($_POST['license_key'] ?? '')),
                'total_seats'   => max(1, (int)($_POST['total_seats'] ?? 1)),
                'purchase_date' => trim((string)($_POST['purchase_date'] ?? '')),
                'expiry_date'   => trim((string)($_POST['expiry_date'] ?? '')),
                'notes'         => trim((string)($_POST['notes'] ?? '')),
            ];

            if ($data['name'] === '') {
                flash('license_msg', 'اسم الترخيص مطلوب', 'alert alert-danger');
                $this->view('licenses/form', ['mode' => 'edit', 'license' => (object)array_merge((array)$license, $data)]);
                return;
            }

            if ($this->licenseModel->update($id, $data)) {
                if (class_exists('ActionLog')) {
                    ActionLog::record([
                        'module'      => 'assets',
                        'action_type' => 'update',
                        'item_id'     => $id,
                        'item_name'   => 'ترخيص: ' . $data['name'],
                        'note'        => "تحديث بيانات الترخيص (المقاعد: {$data['total_seats']})",
                    ]);
                }
                flash('license_msg', 'تم تحديث بيانات الترخيص');
                redirect('index.php?page=licenses/show&id=' . $id);
                return;
            }
        }

        $this->view('licenses/form', [
            'mode'    => 'edit',
            'license' => $license,
        ]);
    }

    public function show($id = null)
    {
        $id = (int)($id ?? $_GET['id'] ?? 0);
        $license = $this->licenseModel->getById($id);
        if (!$license) {
            flash('license_msg', 'الترخيص غير موجود', 'alert alert-danger');
            redirect('index.php?page=licenses/index');
            return;
        }

        $assignments     = $this->licenseModel->getAssignments($id);
        $availableAssets = $this->licenseModel->getUnassignedAssets($id) ?: [];

        // تصفية قائمة الأجهزة المتاحة للتفعيل حسب نطاق المواقع المسموح به للمستخدم
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowedLocs !== null) {
            $availableAssets = array_values(array_filter($availableAssets, fn($a) => $this->isAssetInScope($a)));
        }

        $this->view('licenses/show', [
            'license'          => $license,
            'assignments'      => $assignments,
            'available_assets' => $availableAssets,
        ]);
    }

    public function assign()
    {
        if (function_exists('requireCan')) {
            requireCan('licenses.assign', 'licenses/index');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=licenses/index');
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=licenses/index');
        }

        $licenseId = (int)($_POST['license_id'] ?? 0);
        $assetId   = (int)($_POST['asset_id'] ?? 0);
        $uid       = (int)($_SESSION['user_id'] ?? 0);

        if ($licenseId <= 0 || $assetId <= 0) {
            flash('license_msg', 'الرجاء اختيار الجهاز أولاً', 'alert alert-danger');
            redirect('index.php?page=licenses/show&id=' . $licenseId);
            return;
        }

        $asset = method_exists($this->assetModel, 'getAssetById')
            ? $this->assetModel->getAssetById($assetId)
            : null;

        if (!$asset || !$this->isAssetInScope($asset)) {
            flash('license_msg', 'هذا الجهاز غير موجود أو خارج نطاق المواقع المصرح لك بها', 'alert alert-danger');
            redirect('index.php?page=licenses/show&id=' . $licenseId);
            return;
        }

        $res = $this->licenseModel->assignToAsset($licenseId, $assetId, $uid);
        if ($res['ok'] && class_exists('ActionLog')) {
            $lic  = $this->licenseModel->getById($licenseId);
            $aTag = $asset->asset_tag ?? "#{$assetId}";
            ActionLog::record([
                'module'      => 'assets',
                'action_type' => 'transfer',
                'item_id'     => $licenseId,
                'item_name'   => 'ترخيص: ' . ($lic->name ?? "#{$licenseId}"),
                'location_id' => !empty($asset->location_id) ? (int)$asset->location_id : null,
                'note'        => "تفعيل مقعد ترخيص على الجهاز [{$aTag}]",
            ]);
        }

        flash('license_msg', $res['message'], $res['ok'] ? 'alert alert-success' : 'alert alert-danger');
        redirect('index.php?page=licenses/show&id=' . $licenseId);
    }

    public function unassign()
    {
        if (function_exists('requireCan')) {
            requireCan('licenses.assign', 'licenses/index');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=licenses/index');
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=licenses/index');
        }

        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $licenseId    = (int)($_POST['license_id'] ?? 0);

        // التحقق من نطاق المواقع للجهاز المرتبط قبل سحب المقعد
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowedLocs !== null && $assignmentId > 0) {
            $assignments = $this->licenseModel->getAssignments($licenseId) ?: [];
            foreach ($assignments as $asg) {
                if ((int)($asg->id ?? 0) === $assignmentId) {
                    $asgAssetId = (int)($asg->asset_id ?? 0);
                    $asgAsset   = ($asgAssetId > 0 && method_exists($this->assetModel, 'getAssetById'))
                        ? $this->assetModel->getAssetById($asgAssetId)
                        : null;
                    if ($asgAsset && !$this->isAssetInScope($asgAsset)) {
                        flash('license_msg', 'لا تملك صلاحية سحب ترخيص من جهاز خارج نطاق مواقعك', 'alert alert-danger');
                        redirect('index.php?page=licenses/show&id=' . $licenseId);
                        return;
                    }
                    break;
                }
            }
        }

        $removed = $this->licenseModel->unassign($assignmentId);
        if ($removed) {
            if (class_exists('ActionLog')) {
                $lic      = $this->licenseModel->getById($licenseId);
                $aTag     = $removed->asset_tag ?? "#{$removed->asset_id}";
                $remAsset = (!empty($removed->asset_id) && method_exists($this->assetModel, 'getAssetById'))
                    ? $this->assetModel->getAssetById((int)$removed->asset_id)
                    : null;

                ActionLog::record([
                    'module'      => 'assets',
                    'action_type' => 'transfer',
                    'item_id'     => $licenseId,
                    'item_name'   => 'ترخيص: ' . ($lic->name ?? "#{$licenseId}"),
                    'location_id' => !empty($remAsset->location_id) ? (int)$remAsset->location_id : null,
                    'note'        => "إلغاء ربط الترخيص من الجهاز [{$aTag}] واستعادة المقعد",
                ]);
            }
            flash('license_msg', 'تم فك ارتباط الترخيص واستعادة المقعد بنجاح');
        } else {
            flash('license_msg', 'تعذر إلغاء الربط', 'alert alert-danger');
        }

        redirect('index.php?page=licenses/show&id=' . $licenseId);
    }

    public function delete()
    {
        if (function_exists('requireCan')) {
            requireCan('licenses.delete', 'licenses/index');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=licenses/index');
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=licenses/index');
        }

        $id  = (int)($_POST['id'] ?? 0);
        $lic = $this->licenseModel->getById($id);

        if ($lic && $this->licenseModel->delete($id)) {
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'assets',
                    'action_type' => 'delete',
                    'item_id'     => $id,
                    'item_name'   => 'ترخيص: ' . ($lic->name ?? "#{$id}"),
                    'note'        => 'حذف ترخيص البرنامج وجميع ارتباطاته',
                ]);
            }
            flash('license_msg', 'تم حذف الترخيص');
        }

        redirect('index.php?page=licenses/index');
    }
}