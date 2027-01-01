<?php

if (!class_exists('Lab') && defined('APPROOT') && is_file(APPROOT . '/models/Lab.php')) {
    require_once APPROOT . '/models/Lab.php';
}
if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}
if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
    require_once APPROOT . '/models/DeviceSpec.php';
}

class LabsController extends Controller
{
    private $labModel;

    public function __construct()
    {
        if (function_exists('requireCan')) {
            requireCan('labs.view', 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        }
        $this->labModel = new Lab();
    }

    private function log(string $type, ?int $id, string $name, string $note): void
    {
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'labs',
                'action_type' => $type,
                'item_id'     => $id,
                'item_name'   => $name,
                'note'        => $note,
            ]);
        }
    }

    private function locations(): array
    {
        try {
            $loc = $this->model('Location');
            $all = $loc && method_exists($loc, 'getAll') ? ($loc->getAll() ?: []) : [];
            $allowed = $this->labModel->allowedLocationIdsForCurrentUser();
            if (is_array($allowed)) {
                $clean = array_map('intval', $allowed);
                $all = array_values(array_filter($all, fn($l) => in_array((int)($l->id ?? 0), $clean, true)));
            }
            return $all;
        } catch (Throwable $e) {
            return [];
        }
    }

    /** استدعاء آمن لكتالوج المواصفات: غياب النموذج أو أي خطأ لا يكسر المعامل */
    private function specCall(string $method, array $args = [])
    {
        try {
            if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
                require_once APPROOT . '/models/DeviceSpec.php';
            }
            if (!class_exists('DeviceSpec') || !method_exists('DeviceSpec', $method)) {
                return null;
            }
            $model = new DeviceSpec();
            return $model->$method(...$args);
        } catch (Throwable $e) {
            // لا استدعاء static بديل: كان يخفي الخطأ الأصلي ويفشل بصمت
            error_log("[LabsController::specCall {$method}] " . $e->getMessage());
            return null;
        }
    }

    /** معمل داخل نطاق مواقع المستخدم، وإلا رسالة «مو موجود» بدون تسريب */
    private function guardLab(int $id)
    {
        $lab = $id > 0 ? $this->labModel->getById($id) : null;
        if (!$lab || !$this->labModel->labInCurrentScope($lab)) {
            flash('labs_msg', t('msg_labs_not_found'), 'alert alert-danger');
            redirect(url('labs/index'));
            return null;
        }
        return $lab;
    }

    private function backfillSpecs(): void
    {
        // كتابة/إنشاء بطاقات: لا تُحرَّك بصلاحية العرض فقط (GET)
        // ولا أثناء معاينة حساب موظف (وضع القراءة بس)
        if (!empty($_SESSION['impersonator'])) {
            return;
        }
        if (function_exists('can') && !can('labs.create') && !can('labs.edit')) {
            return;
        }
        $this->specCall('backfillFromLabGroups');
    }

    private function specsList(): array
    {
        $specs = $this->specCall('getAll', ['']);
        return is_array($specs) ? $specs : [];
    }

    /** ربط مجموعة بالكتالوج: spec_id المختار، أو إنشاء/إيجاد مدخل من مواصفاتها */
    private function resolveGroupSpec(array $g, int $postedSpecId = 0): array
    {
        $g = Lab::normalizeGroup($g);
        $specFields = ['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'];
        if ($postedSpecId > 0) {
            $spec = $this->specCall('getById', [$postedSpecId]);
            if ($spec) {
                $spec = is_object($spec) ? get_object_vars($spec) : (array)$spec;
                if (trim((string)($g['device_type'] ?? '')) === '') {
                    $g['device_type'] = trim((string)($spec['name'] ?? ''));
                }
                foreach ($specFields as $f) {
                    if (trim((string)($g[$f] ?? '')) === '' && trim((string)($spec[$f] ?? '')) !== '') {
                        $g[$f] = trim((string)$spec[$f]);
                    }
                }
                $g['spec_id'] = $postedSpecId;
                return $g;
            }
            // مدخل محذوف/غير متاح: نكمل يدوياً بدل كسر الحفظ
        }
        if (trim((string)($g['device_type'] ?? '')) !== '') {
            $data = ['name' => trim((string)$g['device_type']), 'device_type' => trim((string)$g['device_type'])];
            foreach ($specFields as $f) {
                $data[$f] = trim((string)($g[$f] ?? ''));
            }
            $specId = (int)($this->specCall('findOrCreate', [$data]) ?? 0);
            if ($specId > 0) {
                $g['spec_id'] = $specId;
            } else {
                error_log('[LabsController::resolveGroupSpec] no device type created for '
                    . (string)$g['device_type']);
            }
        }
        return $g;
    }

    private function linkGroupSpec(int $groupId, array $g): void
    {
        if ($groupId > 0) {
            $this->specCall('linkLabGroup', [$groupId, $g]);
        }
    }

    public function index()
    {
        $this->backfillSpecs();
        if (class_exists('Location') && Location::canMaintainBuildingTree()) {
            $this->labModel->syncAllLocations();
        }
        $q      = trim((string)($_GET['q'] ?? ''));
        $campus = trim((string)($_GET['campus'] ?? ''));
        $allowed = $this->labModel->allowedLocationIdsForCurrentUser();
        $labs   = $this->labModel->getAll($q, $campus, $allowed);

        $byCampus = [];
        $totals   = ['labs' => 0, 'devices' => 0, 'monitors' => 0, 'groups' => 0,
                     'device_types' => (int)($this->specCall('countAll') ?? 0)];
        foreach ($labs as $lab) {
            $c = trim((string)($lab->campus ?? '')) !== '' ? (string)$lab->campus : t('labs_no_campus');
            // شجرة العرض: مقر ← مبنى (من بادئة اسم المعمل) ← معامله
            $building = '';
            $lab->display_name = trim((string)$lab->name);
            if (class_exists('Location')) {
                [$building, $cleanName] = Location::parseBuildingPrefix((string)$lab->name);
                if ($building !== '') $lab->display_name = $cleanName;
            }
            $lab->building_name = $building !== '' ? $building : t('labs_no_building');
            $byCampus[$c]['labs'][] = $lab;
            $byCampus[$c]['devices']  = ($byCampus[$c]['devices'] ?? 0) + (int)$lab->devices_total;
            $byCampus[$c]['monitors'] = ($byCampus[$c]['monitors'] ?? 0) + (int)$lab->monitors_total;
            $byCampus[$c]['buildings'][$lab->building_name]['labs'][] = $lab;
            $byCampus[$c]['buildings'][$lab->building_name]['devices'] =
                ($byCampus[$c]['buildings'][$lab->building_name]['devices'] ?? 0) + (int)$lab->devices_total;
            $byCampus[$c]['buildings'][$lab->building_name]['monitors'] =
                ($byCampus[$c]['buildings'][$lab->building_name]['monitors'] ?? 0) + (int)$lab->monitors_total;
            $totals['labs']++;
            $totals['devices']  += (int)$lab->devices_total;
            $totals['monitors'] += (int)$lab->monitors_total;
            $totals['groups']   += (int)$lab->groups_count;
        }
        foreach ($byCampus as $c => $block) {
            $buildings = $block['buildings'] ?? [];
            uksort($buildings, function ($a, $b) {
                $noBuilding = t('labs_no_building');
                if ($a === $noBuilding) return 1;
                if ($b === $noBuilding) return -1;
                return strnatcasecmp((string)$a, (string)$b);
            });
            $byCampus[$c]['buildings'] = $buildings;
        }

        // مجموعات المعامل المعروضة بس، باستعلام واحد، لتفاصيل التوسيع بنفس الصفحة
        $groupsByLab = $this->labModel->getGroupsForLabs(
            array_map(fn($lab) => (int)$lab->id, $labs)
        );

        $this->view('labs/index', [
            'by_campus' => $byCampus,
            'groups_by_lab' => $groupsByLab,
            'campuses'  => $this->labModel->getCampuses($allowed),
            'q'         => $q,
            'campus'    => $campus,
            'totals'    => $totals,
            'locations' => $this->locations(),
            'preview'   => $_SESSION['labs_import_preview'] ?? null,
        ]);
    }

    /**
     * طباعة كشف المعامل: كل المعامل المطابقة لبحث/فلتر مقر القائمة،
     * بنفس نطاق مواقع المستخدم، وبدون أي مزامنة/كتابة (طباعة بس).
     */
    public function printList()
    {
        // كشف جماعي بنفس بيانات التصدير: صلاحية التصدير، مو العرض بس
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'labs/index');
        }
        $q      = trim((string)($_GET['q'] ?? ''));
        $campus = trim((string)($_GET['campus'] ?? ''));
        $allowed = $this->labModel->allowedLocationIdsForCurrentUser();
        $labs   = $this->labModel->getAll($q, $campus, $allowed);

        $byCampus = [];
        $totals   = ['labs' => 0, 'devices' => 0, 'monitors' => 0, 'groups' => 0];
        foreach ($labs as $lab) {
            $c = trim((string)($lab->campus ?? '')) !== '' ? (string)$lab->campus : t('labs_no_campus');
            // شجرة العرض: مقر ← مبنى (من بادئة اسم المعمل) ← معامله
            $building = '';
            $lab->display_name = trim((string)$lab->name);
            if (class_exists('Location')) {
                [$building, $cleanName] = Location::parseBuildingPrefix((string)$lab->name);
                if ($building !== '') $lab->display_name = $cleanName;
            }
            $lab->building_name = $building !== '' ? $building : t('labs_no_building');
            $byCampus[$c]['labs'][] = $lab;
            $byCampus[$c]['devices']  = ($byCampus[$c]['devices'] ?? 0) + (int)$lab->devices_total;
            $byCampus[$c]['monitors'] = ($byCampus[$c]['monitors'] ?? 0) + (int)$lab->monitors_total;
            $byCampus[$c]['buildings'][$lab->building_name]['labs'][] = $lab;
            $byCampus[$c]['buildings'][$lab->building_name]['devices'] =
                ($byCampus[$c]['buildings'][$lab->building_name]['devices'] ?? 0) + (int)$lab->devices_total;
            $byCampus[$c]['buildings'][$lab->building_name]['monitors'] =
                ($byCampus[$c]['buildings'][$lab->building_name]['monitors'] ?? 0) + (int)$lab->monitors_total;
            $totals['labs']++;
            $totals['devices']  += (int)$lab->devices_total;
            $totals['monitors'] += (int)$lab->monitors_total;
            $totals['groups']   += (int)$lab->groups_count;
        }
        foreach ($byCampus as $c => $block) {
            $buildings = $block['buildings'] ?? [];
            uksort($buildings, function ($a, $b) {
                $noBuilding = t('labs_no_building');
                if ($a === $noBuilding) return 1;
                if ($b === $noBuilding) return -1;
                return strnatcasecmp((string)$a, (string)$b);
            });
            $byCampus[$c]['buildings'] = $buildings;
        }

        $this->view('labs/print', [
            'by_campus' => $byCampus,
            'q'         => $q,
            'campus'    => $campus,
            'totals'    => $totals,
        ]);
    }

    public function show()
    {
        $id  = (int)($_GET['id'] ?? 0);
        $lab = $this->guardLab($id);
        if (!$lab) {
            return;
        }
        $this->backfillSpecs();
        $this->view('labs/show', [
            'lab'       => $lab,
            'groups'    => $this->labModel->getGroups($id),
            'locations' => $this->locations(),
            'specs'     => $this->specsList(),
        ]);
    }

    /** إنشاء/تعديل معمل (POST من نموذج/مودال) */
    public function save()
    {
        $id = (int)($_POST['id'] ?? 0);
        if (function_exists('requireCan')) {
            requireCan($id > 0 ? 'labs.edit' : 'labs.create', 'labs/index');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('labs/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('labs/index'));
        }
        $data = [
            // «مبنى G - F1-8» و«G - F1-8» هوية وحدة واسم محفوظ واحد
            'name'        => Lab::canonicalName((string)($_POST['name'] ?? '')),
            'campus'      => trim((string)($_POST['campus'] ?? '')),
            'location_id' => 0, // يُربط تلقائياً بموقع المعمل تحت مقره
            'notes'       => trim((string)($_POST['notes'] ?? '')),
        ];
        if ($data['name'] === '') {
            flash('labs_msg', t('msg_labs_name_required'), 'alert alert-danger');
            redirect(url('labs/index'));
            return;
        }
        $before = null;
        if ($id > 0) {
            $before = $this->guardLab($id);
            if (!$before) {
                return;
            }
        }
        // وجهة بدقة المبنى: نطاق مبنى 1 ما ينقل/ينشئ معملاً بمبنى 19
        if (!$this->labModel->labWriteDestinationInScope($data['campus'], $data['name'], $before)) {
            flash('labs_msg', t('msg_labs_out_of_scope'), 'alert alert-danger');
            redirect(url('labs/index'));
            return;
        }
        try {
            if ($id > 0) {
                $data['location_id'] = (int)($before->location_id ?? 0);
                $this->labModel->update($id, $data);
                $locId = $this->labModel->syncLocation($id, class_exists('Location') && Location::canMaintainBuildingTree());
                $this->log('update', $id, $data['name'],
                    'زامن موقع المعمل بصفحة المواقع' . ($locId ? " (موقع #{$locId})" : ''));
                $this->log('update', $id, $data['name'], 'عدّل بيانات المعمل (' . $data['campus'] . ')');
                flash('labs_msg', t('msg_labs_updated'));
                redirect(url('labs/show', ['id' => $id]));
            } else {
                $newId = $this->labModel->create($data);
                $locId = $this->labModel->syncLocation($newId, class_exists('Location') && Location::canMaintainBuildingTree());
                $this->log('create', $newId, $data['name'],
                    'أضاف موقع المعمل في صفحة المواقع ضمن مقره' . ($locId ? " (موقع #{$locId})" : ''));
                $this->log('create', $newId, $data['name'], 'أضاف معمل جديد (' . $data['campus'] . ')');
                flash('labs_msg', t('msg_labs_created'));
                redirect(url('labs/show', ['id' => $newId]));
            }
        } catch (Throwable $e) {
            flash('labs_msg', t('msg_labs_duplicate'), 'alert alert-danger');
            redirect(url('labs/index'));
        }
    }

    public function delete()
    {
        if (function_exists('requireCan')) {
            requireCan('labs.delete', 'labs/index');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('labs/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('labs/index'));
        }
        $id  = (int)($_POST['id'] ?? 0);
        $lab = $this->guardLab($id);
        if (!$lab) {
            return;
        }
        $locId = (int)($lab->location_id ?? 0);
        if ($lab && $this->labModel->delete($id)) {
            $locDeleted = $this->labModel->deleteSyncedLocation($locId ?: null);
            $this->log('delete', $id, (string)$lab->name, $locDeleted
                ? 'تم حذف موقع المعمل من صفحة المواقع'
                : 'تم الإبقاء على موقع المعمل في صفحة المواقع لارتباطه بعناصر أخرى');
            $this->log('delete', $id, (string)$lab->name, 'حذف معمل ومجموعات أجهزته (' . (string)$lab->campus . ')');
            flash('labs_msg', t('msg_labs_deleted'));
        }
        redirect(url('labs/index'));
    }

    // ---------- مجموعات الأجهزة ----------

    private function groupDataFromPost(): array
    {
        $g = [];
        foreach (Lab::GROUP_FIELDS as $f) {
            $g[$f] = ($f === 'device_count' || $f === 'monitor_count')
                ? max(0, (int)($_POST[$f] ?? 0))
                : trim((string)($_POST[$f] ?? ''));
        }
        return $g;
    }

    public function groupSave()
    {
        $groupId = (int)($_POST['group_id'] ?? 0);
        $labId   = (int)($_POST['lab_id'] ?? 0);
        if (function_exists('requireCan')) {
            requireCan($groupId > 0 ? 'labs.edit' : 'labs.create', 'labs/index');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('labs/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('labs/index'));
        }
        $lab = $this->guardLab($labId);
        if (!$lab) {
            return;
        }
        if ($groupId > 0) {
            $existingGroup = $this->labModel->getGroupById($groupId);
            if (!$existingGroup || (int)$existingGroup->lab_id !== $labId) {
                flash('labs_msg', t('msg_labs_not_found'), 'alert alert-danger');
                redirect(url('labs/show', ['id' => $labId]));
                return;
            }
        }
        $g = $this->resolveGroupSpec($this->groupDataFromPost(), (int)($_POST['spec_id'] ?? 0));
        // مجموعة شاشات فقط (نوع فارغ من الاستيراد) تبقى قابلة
        // للتعديل بنوع فارغ ما دامت شاشاتها معدودة، بلا اختراع نوع
        $monitorOnly = $groupId > 0 && isset($existingGroup)
            && trim((string)($existingGroup->device_type ?? '')) === ''
            && (int)($g['monitor_count'] ?? 0) > 0;
        if ($g['device_type'] === '' && !$monitorOnly) {
            flash('labs_msg', t('msg_labs_group_type_required'), 'alert alert-danger');
            redirect(url('labs/show', ['id' => $labId]));
            return;
        }
        try {
            if ($groupId > 0) {
                $this->labModel->updateGroup($groupId, $g);
                $this->linkGroupSpec($groupId, $g);
                $this->log('update', $labId, (string)$lab->name,
                    "عدّل مجموعة أجهزة {$g['device_type']} (العدد: {$g['device_count']})");
                flash('labs_msg', t('msg_labs_group_updated'));
            } else {
                $newGroupId = $this->labModel->addGroup($labId, $g);
                $this->linkGroupSpec((int)$newGroupId, $g);
                $this->log('create', $labId, (string)$lab->name,
                    "أضاف مجموعة أجهزة {$g['device_type']} (العدد: {$g['device_count']})");
                flash('labs_msg', t('msg_labs_group_added'));
            }
        } catch (Throwable $e) {
            flash('labs_msg', t('msg_labs_group_duplicate'), 'alert alert-danger');
        }
        redirect(url('labs/show', ['id' => $labId]));
    }

    public function groupDelete()
    {
        if (function_exists('requireCan')) {
            requireCan('labs.delete', 'labs/index');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('labs/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('labs/index'));
        }
        $groupId = (int)($_POST['group_id'] ?? 0);
        $labId   = (int)($_POST['lab_id'] ?? 0);
        $group   = $this->labModel->getGroupById($groupId);
        if ($group && (int)$group->lab_id === $labId && $this->guardLab($labId)
            && $this->labModel->deleteGroup($groupId)) {
            $lab = $this->labModel->getById($labId);
            $this->log('delete', $labId, (string)($lab->name ?? ''),
                "حذف مجموعة أجهزة {$group->device_type} (العدد: {$group->device_count})");
            flash('labs_msg', t('msg_labs_group_deleted'));
        }
        redirect(url('labs/show', ['id' => $labId]));
    }

    /** تعديل سريع للعدد من أزرار + / − */
    public function groupAdjust()
    {
        if (function_exists('requireCan')) {
            requireCan('labs.edit', 'labs/index');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('labs/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('labs/index'));
        }
        $groupId = (int)($_POST['group_id'] ?? 0);
        $labId   = (int)($_POST['lab_id'] ?? 0);
        $delta   = ((int)($_POST['delta'] ?? 0)) >= 0 ? 1 : -1;
        $before  = $this->labModel->getGroupById($groupId);
        if (!$before || (int)$before->lab_id !== $labId || !$this->guardLab($labId)) {
            redirect(url('labs/index'));
            return;
        }
        $after   = $this->labModel->adjustGroupCount($groupId, $delta);
        if ($before && $after !== null) {
            $lab = $this->labModel->getById($labId);
            $this->log('update', $labId, (string)($lab->name ?? ''),
                "عدّل عدد أجهزة {$before->device_type}: {$before->device_count} ← {$after}");
        }
        redirect(url('labs/show', ['id' => $labId]));
    }

    // ---------- التصدير ----------

    private function censusExportLib(): bool
    {
        if (!class_exists('CensusExcelExport') && defined('APPROOT')
            && is_file(APPROOT . '/libraries/CensusExcelExport.php')) {
            require_once APPROOT . '/libraries/CensusExcelExport.php';
        }
        return class_exists('CensusExcelExport');
    }

    /**
     * عناصر التصدير بصيغة الحصر مع احترام بحث الصفحة وفلتر المقر:
     * كل عنصر مجموعة أجهزة داخل معملها، والمعمل بلا مجموعات يظهر
     * بسطر فارغ المواصفات حتى لا يختفي من الملف.
     */
    private function censusItems(): array
    {
        $q      = trim((string)($_GET['q'] ?? ''));
        $campus = trim((string)($_GET['campus'] ?? ''));
        $items  = [];
        // مواصفات النوع المرتبط احتياطاً عند فراغ قيمة بالمجموعة
        $specsById = [];
        foreach ($this->specsList() as $sp) {
            $specsById[(int)($sp->id ?? 0)] = $sp;
        }
        foreach ($this->labModel->getAllGroupsWithLab($this->labModel->allowedLocationIdsForCurrentUser()) as $r) {
            $rowCampus = trim((string)($r->campus ?? ''));
            if ($campus !== '' && mb_strtolower($rowCampus) !== mb_strtolower($campus)) {
                continue;
            }
            if ($q !== '') {
                $needle = mb_strtolower($q);
                $labMatch = mb_strpos(mb_strtolower((string)($r->lab_name ?? '')), $needle) !== false
                    || mb_strpos(mb_strtolower($rowCampus), $needle) !== false;
                $groupMatch = mb_strpos(mb_strtolower((string)($r->device_type ?? '')), $needle) !== false
                    || mb_strpos(mb_strtolower((string)($r->cpu ?? '')), $needle) !== false;
                if (!$labMatch && !$groupMatch) {
                    continue;
                }
            }
            $items[] = [
                'campus' => $rowCampus,
                'lab'    => (string)($r->lab_name ?? ''),
                'group'  => $r,
                'spec'   => $specsById[(int)($r->spec_id ?? 0)] ?? null,
            ];
        }
        return $items;
    }

    /**
     * تصدير المعامل Excel بنفس تنسيق ملف الحصر الأصلي:
     * ورقة RTL لكل مقر وبنفس ترتيب الأعمدة، فيمكن إعادة استيراده
     * من صفحة المعامل مباشرة. يسقط إلى CSV عند غياب zip/vendor.
     */
    public function exportExcel()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'labs/index');
        }
        $items = $this->censusItems();
        $groupsCount = 0;
        foreach ($items as $item) {
            if (!empty($item['group']->id)) $groupsCount++;
        }
        $sheets = $this->censusExportLib()
            ? CensusExcelExport::sheets($items, [], t('labs_no_campus'))
            : [];
        $xlsx = $sheets !== [] ? ExcelExport::build($sheets, true) : null;
        $this->log('export', null, t('labs_title'), t('labs_export_excel_log', [
            'format' => $xlsx !== null ? 'XLSX' : 'CSV',
            'count'  => $groupsCount,
        ]));
        if ($xlsx !== null) {
            ExcelExport::send($xlsx, $sheets, 'labs_census_' . date('Y-m-d_His'));
        }
        $this->sendCensusCsv($items);
    }

    public function exportCsv()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'labs/index');
        }
        $items = $this->censusItems();
        $this->log('export', null, t('labs_title'), 'صدّر ملخص المعامل ومجموعات الأجهزة CSV');
        $this->sendCensusCsv($items);
    }

    /** CSV بنفس أعمدة الحصر + عمود المقر أخيراً (CSV لا يدعم الأوراق) */
    private function sendCensusCsv(array $items): void
    {
        $headers = $this->censusExportLib()
            ? CensusExcelExport::headers()
            : ['ح', 'معمل', 'نوع الجهاز', 'المعالج', 'بطاقة الرسوميات', 'الذاكرة العشوائية', 'التخزين',
               'مزود الطاقة', 'النظام', 'الإنترنت', 'عدد الأجهزة', 'نوع الشاشة',
               'عدد الشاشات', 'التطوير', 'نظام ويندوز', 'البرامج والتحديثات'];
        $rows = [array_merge($headers, [t('labs_campus')])];
        $seqByCampus = [];
        foreach ($items as $item) {
            $campus = (string)($item['campus'] ?? '');
            $seqByCampus[$campus] = ($seqByCampus[$campus] ?? 0) + 1;
            $row = $this->censusExportLib()
                ? CensusExcelExport::row($seqByCampus[$campus], (string)$item['lab'], $item['group'], $item['spec'] ?? null)
                : [$seqByCampus[$campus], (string)$item['lab']];
            $row[] = $campus;
            $rows[] = $row;
        }
        ExcelExport::sendCsv($rows, 'labs_census_' . date('Y-m-d'));
    }

    // ---------- استيراد ملف المعامل متعدد الأوراق ----------

    /** خريطة عناوين الأعمدة (عربي/إنجليزي) إلى حقول المجموعة أو اسم المعمل */
    private function headerMap(): array
    {
        return [
            'ح' => '_ignore', 'م' => '_ignore', '#' => '_ignore', 'no' => '_ignore', 'no.' => '_ignore',
            'معمل' => 'lab_name', 'المعمل' => 'lab_name', 'اسم المعمل' => 'lab_name',
            'رقم المعمل' => 'lab_name', 'المبنى' => '_building', 'رقم المبنى' => '_building',
            'building' => '_building',
            'lab' => 'lab_name', 'lab name' => 'lab_name', 'room' => 'lab_name',
            'نوع الجهاز' => 'device_type', 'الجهاز' => 'device_type', 'الموديل' => 'device_type',
            'device' => 'device_type', 'device type' => 'device_type', 'model' => 'device_type',
            'المعالج' => 'cpu', 'cpu' => 'cpu', 'processor' => 'cpu',
            'كرت الشاشة' => 'gpu', 'بطاقة الرسوميات' => 'gpu', 'كرت شاشة' => 'gpu', 'gpu' => 'gpu', 'graphics' => 'gpu',
            'الرام' => 'ram', 'الذاكرة العشوائية' => 'ram', 'الرامات' => 'ram', 'ram' => 'ram', 'memory' => 'ram',
            'الذاكرة' => '_memory', 'التخزين' => 'storage', 'الهارد' => 'storage',
            'storage' => 'storage', 'hdd' => 'storage', 'ssd' => 'storage',
            'مزود الطاقة' => 'psu', 'الباور' => 'psu', 'psu' => 'psu', 'power' => 'psu', 'power supply' => 'psu',
            'النظام' => 'os', 'نظام التشغيل' => 'os', 'os' => 'os', 'system' => 'os', 'operating system' => 'os',
            'الانترنت' => 'network', 'الإنترنت' => 'network', 'انترنت' => 'network', 'الشبكة' => 'network',
            'network' => 'network', 'internet' => 'network',
            'العدد الاجهزة' => 'device_count', 'عدد الاجهزة' => 'device_count',
            'عدد الأجهزة' => 'device_count', 'عدد الاحهزة' => 'device_count', 'العدد' => 'device_count',
            'devices' => 'device_count', 'device count' => 'device_count', 'count' => 'device_count',
            'نوع الشاشة' => 'monitor_type', 'الشاشة' => 'monitor_type',
            'monitor' => 'monitor_type', 'monitor type' => 'monitor_type',
            'العدد الشاشات' => 'monitor_count', 'عدد الشاشات' => 'monitor_count',
            'monitors' => 'monitor_count', 'monitor count' => 'monitor_count',
            'التطوير' => 'upgrade_status', 'حالة التطوير' => 'upgrade_status', 'upgrade' => 'upgrade_status',
            'الويندوز' => 'windows', 'نظام ويندوز' => 'windows', 'ويندوز' => 'windows', 'windows' => 'windows',
            'البرامج والتحديثات' => 'software', 'البرامج' => 'software', 'software' => 'software',
            'software & updates' => 'software', 'software and updates' => 'software',
            'ملاحظات' => 'notes', 'notes' => 'notes',
        ];
    }

    /**
     * عدد من خلية حصر: «39\\1» و«11| 2» تعني مجموعتين (39+1، 11+2)
     * فيُجمع كل رقم بدل لصق الأرقام (391). يدعم الأرقام العربية.
     */
    private function parseCount(string $v): int
    {
        $v = strtr(trim($v), ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
                               '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        if (!preg_match_all('/\d+/', $v, $m)) {
            return 0;
        }
        return array_sum(array_map('intval', $m[0]));
    }

    private function normalizeHeader(string $h): string
    {
        $h = mb_strtolower(trim($h));
        $h = preg_replace('/\s+/u', ' ', $h);
        // توحيد صور الألف والتاء المربوطة لتقليل اختلافات الكتابة
        $h = str_replace(['إ', 'أ', 'آ'], 'ا', $h);
        $map = [];
        foreach ($this->headerMap() as $k => $v) {
            $map[str_replace(['إ', 'أ', 'آ'], 'ا', mb_strtolower($k))] = $v;
        }
        return $map[$h] ?? '';
    }

    /** «بدون مقر»/«No campus» اسم ورقة عرضي، مو مقر حقيقي: يرجع فارغاً */
    private function normalizeImportCampus(string $campus): string
    {
        $campus = trim($campus);
        $sentinels = ['بدون مقر', 'no campus'];
        if (function_exists('t')) {
            $sentinels[] = mb_strtolower(trim(t('labs_no_campus')));
            $sentinels[] = mb_strtolower(trim(t('specs_export_no_campus')));
        }
        return in_array(mb_strtolower($campus), array_unique($sentinels), true) ? '' : $campus;
    }

    /**
     * اسم ورقة مقصوص لحد Excel (31 حرفاً) أو منظف من رموز ممنوعة:
     * يطابَق بمقر موجود وحيد ينتج نفس اسم الورقة عند التصدير،
     * فيرجع الاسم الكامل بدل إنشاء مقر مقصوص مكرر.
     * @return array{campus:string,ambiguous:bool}
     */
    private function resolveSheetCampus(string $sheetName): array
    {
        $campus = $this->normalizeImportCampus($sheetName);
        if ($campus === '') {
            return ['campus' => '', 'ambiguous' => false];
        }
        $existing = [];
        try {
            $existing = $this->labModel->getCampuses() ?: [];
        } catch (Throwable $e) {
            $existing = [];
        }
        if (in_array($campus, $existing, true)) {
            return ['campus' => $campus, 'ambiguous' => false];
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
                continue;
            }
            // لاحقة التفريد عند تشابه الأسماء المقصوصة: «... (2)»
            if (preg_match('/^(.*) \(\d+\)$/u', $campus, $m)
                && mb_substr($clean($known), 0, mb_strlen($m[1])) === $m[1]
                && mb_strlen($clean($known)) > mb_strlen($m[1])) {
                $candidates[] = $known;
            }
        }
        $candidates = array_values(array_unique($candidates));
        if (count($candidates) === 1) {
            return ['campus' => $candidates[0], 'ambiguous' => false];
        }
        // أكثر من مقر ينتج نفس الورقة: التخمين يزرع المعامل بمقر غلط،
        // فتُتخطى الورقة وتظهر بعدّاد المتخطى بدل إنشاء مقر مقصوص
        return ['campus' => $campus, 'ambiguous' => count($candidates) > 1];
    }

    public function importPreview()
    {
        if (function_exists('requireCan')) {
            requireCan('labs.create', 'labs/index');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('labs/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('labs/index'));
        }
        if (empty($_FILES['labs_file']['tmp_name']) || !is_uploaded_file($_FILES['labs_file']['tmp_name'])) {
            flash('labs_msg', t('msg_labs_import_choose'), 'alert alert-danger');
            redirect(url('labs/index'));
            return;
        }
        if ((int)($_FILES['labs_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || (int)($_FILES['labs_file']['size'] ?? 0) > 10 * 1024 * 1024) {
            flash('labs_msg', t('msg_labs_import_unreadable'), 'alert alert-danger');
            redirect(url('labs/index'));
            return;
        }
        $fileName = (string)($_FILES['labs_file']['name'] ?? '');
        $ext      = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            flash('labs_msg', t('msg_labs_import_xlsx_only'), 'alert alert-danger');
            redirect(url('labs/index'));
            return;
        }
        if (!class_exists('XlsxReader') && defined('APPROOT') && is_file(APPROOT . '/libraries/XlsxReader.php')) {
            require_once APPROOT . '/libraries/XlsxReader.php';
        }
        $sheets = class_exists('XlsxReader')
            ? XlsxReader::readAllSheets((string)$_FILES['labs_file']['tmp_name'])
            : [];
        $readerError = class_exists('XlsxReader') && method_exists('XlsxReader', 'lastError')
            ? XlsxReader::lastError() : '';
        if ($sheets === [] || $readerError === 'truncated') {
            $msgKey = $readerError === 'truncated'
                ? 'msg_xlsx_truncated'
                : (in_array($readerError, ['needs_zip', 'no_simplexml'], true)
                    ? 'msg_xlsx_needs_zip' : 'msg_labs_import_unreadable');
            flash('labs_msg', t($msgKey), 'alert alert-danger');
            redirect(url('labs/index'));
            return;
        }
        $hiddenSkipped = class_exists('XlsxReader') && method_exists('XlsxReader', 'hiddenSheetsSkipped')
            ? XlsxReader::hiddenSheetsSkipped() : 0;

        $parsed  = [];   // campus => labName => [groups]
        $unusedTypes = []; // أنواع غير مستخدمة بمعمل (صفوف «بدون مقر» بمعمل فارغ)
        $skipped = 0;
        $skippedDetails = []; // كل صف لم يُقرأ: الورقة ورقم الصف والسبب، لا ضياع بصمت
        $noteSkip = function (string $sheet, int $row, string $reason) use (&$skippedDetails): void {
            if (count($skippedDetails) < 100) {
                $skippedDetails[] = ['sheet' => $sheet, 'row' => $row, 'reason' => $reason];
            }
        };
        $sheetStats = [];
        foreach ($sheets as $sheetName => $rows) {
            $resolvedCampus = $this->resolveSheetCampus((string)$sheetName);
            $campus = $resolvedCampus['campus'];
            $campusLabel = $campus !== '' ? $campus : t('labs_no_campus');
            if ($resolvedCampus['ambiguous']) {
                $sheetStats[] = ['campus' => trim((string)$sheetName), 'labs' => 0, 'groups' => 0,
                                 'devices' => 0, 'monitors' => 0,
                                 'skipped' => count($rows), 'ambiguous_campus' => true];
                $noteSkip(trim((string)$sheetName), 0, 'ambiguous_campus');
                $skipped += count($rows);
                continue;
            }
            if (count($rows) < 2) {
                $sheetStats[] = ['campus' => $campusLabel, 'labs' => 0, 'groups' => 0,
                                 'devices' => 0, 'monitors' => 0, 'skipped' => 0];
                continue;
            }
            // صف العناوين: أول صف فيه «معمل» أو «نوع الجهاز»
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
                if (in_array('lab_name', $map, true) || in_array('device_type', $map, true)) {
                    $headerIdx = $i;
                    $colMap    = $map;
                    break;
                }
            }
            if ($headerIdx < 0) {
                $sheetStats[] = ['campus' => $campusLabel, 'labs' => 0, 'groups' => 0,
                                 'devices' => 0, 'monitors' => 0,
                                 'skipped' => count($rows), 'no_header' => true];
                $noteSkip(trim((string)$sheetName), 0, 'no_header');
                $skipped += count($rows);
                continue;
            }
            // «الذاكرة» تعني التخزين إن وُجد عمود رام، وتعني الرام إن وُجد عمود تخزين
            foreach ($colMap as $ci => $field) {
                if ($field === '_memory') {
                    $colMap[$ci] = in_array('storage', $colMap, true) && !in_array('ram', $colMap, true)
                        ? 'ram' : 'storage';
                }
            }
            $sheetSkipped = 0;
            $sheetLabs = [];
            $sheetGroups = $sheetDevices = $sheetMonitors = 0;
            $lastLabName  = '';
            $lastBuilding = '';
            for ($i = $headerIdx + 1; $i < count($rows); $i++) {
                $row = (array)$rows[$i];
                if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) {
                    continue;
                }
                $assoc = [];
                foreach ($colMap as $ci => $field) {
                    $assoc[$field] = trim((string)($row[$ci] ?? ''));
                }
                // صفوف مدمجة: اسم المعمل والمبنى يظهران بأول صف فقط ويتكرران ضمنياً
                $building = trim((string)($assoc['_building'] ?? ''));
                if ($building !== '') {
                    $lastBuilding = $building;
                }
                $rawLab = trim((string)($assoc['lab_name'] ?? ''));
                if ($rawLab !== '') {
                    // رقم معمل مجرد يصبح «معمل 101»، ويُسبق بالمبنى إن وُجد.
                    // عمود مبنى G واسم «مبنى G - F1-8» يرجعان لنفس
                    // الاسم المحفوظ «G - F1-8» فلا يتكرر المعمل.
                    $labName = ctype_digit($rawLab) ? 'معمل ' . $rawLab : $rawLab;
                    if ($lastBuilding !== '' && $labName !== $lastBuilding) {
                        $labName = Lab::canonicalName($labName, $lastBuilding);
                    } else {
                        $labName = Lab::canonicalName($labName);
                    }
                    $lastLabName = $labName;
                } else {
                    $labName = $lastLabName;
                }
                $deviceType = trim((string)($assoc['device_type'] ?? ''));
                if (in_array(mb_strtolower($deviceType),
                        ['-', '/', '\\', '\\\\', 'n/a', 'na', 'none', 'null', 'غير محدد', 'لا يوجد'], true)) {
                    $deviceType = ''; // «/» بعمود النوع تعني شاشات فقط أو لا قيمة
                }
                // نوع غير مستخدم بأي معمل (تصدير الكتالوج): معمل فارغ
                // وعدّادا الأجهزة والشاشات فارغان بورقة «بدون مقر»، أو
                // قبل أي معمل بالورقة. لا يُلحق بآخر معمل (خلايا مدمجة)،
                // بل يحفظ كنوع بالكتالوج عند الاعتماد.
                if ($rawLab === '' && $deviceType !== ''
                    && trim((string)($assoc['device_count'] ?? '')) === ''
                    && trim((string)($assoc['monitor_count'] ?? '')) === ''
                    && ($campus === '' || $lastLabName === '')) {
                    $unused = [];
                    foreach (Lab::GROUP_FIELDS as $f) {
                        $unused[$f] = ($f === 'device_count' || $f === 'monitor_count')
                            ? 0
                            : mb_substr(trim((string)($assoc[$f] ?? '')), 0, $f === 'software' || $f === 'notes' ? 2000 : 190);
                    }
                    $unused['device_type'] = $deviceType;
                    $unused['_campus'] = $campus;
                    $unusedTypes[] = Lab::normalizeGroup($unused) + ['_campus' => $campus];
                    continue;
                }
                // معمل بلا مجموعات: صف باسم المعمل وبقية الخلايا فارغة.
                // التصدير يكتبه هيك حتى لا يختفي، والاستيراد كان يتخطاه
                // فيضيع المعمل الفارغ عند إعادة الاستيراد.
                if ($rawLab !== '' && $deviceType === '') {
                    $restEmpty = true;
                    foreach ($assoc as $field => $value) {
                        if (in_array($field, ['lab_name', '_building'], true)) continue;
                        if (trim((string)$value) !== '') { $restEmpty = false; break; }
                    }
                    if ($restEmpty) {
                        if (!isset($parsed[$campus][$labName])) {
                            $parsed[$campus][$labName] = [];
                        }
                        $sheetLabs[$labName] = true;
                        continue;
                    }
                }
                if ($labName === '' || $deviceType === '') {
                    // صف بلا نوع جهاز: شاشات فقط (عسفان مبنى 8 معمل 3:
                    // نوع «/» وشاشتان) أو أجهزة معدودة بنوع placeholder
                    // («/» وعدد 20) — العددان يبقيان كما هما، لا يُصفَّر
                    // عدد الأجهزة ولا يضيع الصف. وصف تكميلي بلا اسم
                    // معمل يُلحق بآخر مجموعة.
                    $devCount = $this->parseCount((string)($assoc['device_count'] ?? '0'));
                    $monCount = $this->parseCount((string)($assoc['monitor_count'] ?? '0'));
                    $monType  = trim((string)($assoc['monitor_type'] ?? ''));
                    if (in_array(mb_strtolower($monType),
                            ['-', '/', '\\\\', '\\\\\\\\', 'n/a', 'na', 'none', 'null', 'غير محدد', 'لا يوجد', '—', '–'], true)) {
                        $monType = '';
                    }
                    $lastIdx = !empty($parsed[$campus][$labName])
                        ? array_key_last($parsed[$campus][$labName]) : null;
                    $attach = $labName !== '' && $devCount === 0 && $lastIdx !== null
                        && ($monCount > 0 || $monType !== '')
                        && ($rawLab === ''
                            || trim((string)($parsed[$campus][$labName][$lastIdx]['device_type'] ?? '')) !== '')
                        && ($monType === ''
                            || trim((string)($parsed[$campus][$labName][$lastIdx]['monitor_type'] ?? '')) === ''
                            || trim((string)($parsed[$campus][$labName][$lastIdx]['monitor_type'] ?? '')) === $monType);
                    if ($attach) {
                        $parsed[$campus][$labName][$lastIdx]['monitor_count'] =
                            (int)($parsed[$campus][$labName][$lastIdx]['monitor_count'] ?? 0) + $monCount;
                        if ($monType !== ''
                            && trim((string)($parsed[$campus][$labName][$lastIdx]['monitor_type'] ?? '')) === '') {
                            $parsed[$campus][$labName][$lastIdx]['monitor_type'] = $monType;
                        }
                        $sheetMonitors += $monCount;
                    } elseif ($labName !== '' && ($devCount > 0 || $monCount > 0 || $monType !== '')) {
                        $group = [];
                        foreach (Lab::GROUP_FIELDS as $f) {
                            $group[$f] = ($f === 'device_count' || $f === 'monitor_count')
                                ? $this->parseCount((string)($assoc[$f] ?? '0'))
                                : mb_substr(trim((string)($assoc[$f] ?? '')), 0, $f === 'software' || $f === 'notes' ? 2000 : 190);
                        }
                        $group['device_type'] = '';
                        $parsed[$campus][$labName][] = Lab::normalizeGroup($group);
                        $sheetLabs[$labName] = true;
                        $sheetGroups++;
                        $sheetDevices  += $devCount;
                        $sheetMonitors += $monCount;
                    } else {
                        $sheetSkipped++;
                        $noteSkip(trim((string)$sheetName), $i + 1,
                            $labName === '' ? 'no_lab' : 'no_type');
                    }
                    continue;
                }
                $group = [];
                foreach (Lab::GROUP_FIELDS as $f) {
                    $group[$f] = ($f === 'device_count' || $f === 'monitor_count')
                        ? $this->parseCount((string)($assoc[$f] ?? '0'))
                        : mb_substr(trim((string)($assoc[$f] ?? '')), 0, $f === 'software' || $f === 'notes' ? 2000 : 190);
                }
                $group['device_type'] = $deviceType;
                $parsed[$campus][$labName][] = Lab::normalizeGroup($group);
                $sheetLabs[$labName] = true;
                $sheetGroups++;
                $sheetDevices  += (int)$group['device_count'];
                $sheetMonitors += (int)$group['monitor_count'];
            }
            $sheetStats[] = [
                'campus'   => $campusLabel,
                'labs'     => count($sheetLabs),
                'groups'   => $sheetGroups,
                'devices'  => $sheetDevices,
                'monitors' => $sheetMonitors,
                'skipped'  => $sheetSkipped,
            ];
            $skipped += $sheetSkipped;
        }

        // معامل برا نطاق المستخدم بدقة المبنى ما تدخل المعاينة ولا
        // الاستيراد: نطاق مبنى 1 ما يستورد معمل مبنى 19 بنفس المقر.
        // معمل قائم موقعه مصرح ويبقى بمكانه يمر (نطاق على معامله).
        $scopeSkipped = 0;
        $scopeSkippedCampuses = [];
        foreach (array_keys($parsed) as $parsedCampus) {
            foreach (array_keys($parsed[$parsedCampus]) as $parsedLabName) {
                $labName = Lab::canonicalName((string)$parsedLabName);
                if ($this->labModel->labWriteDestinationInScope((string)$parsedCampus, $labName)) {
                    continue;
                }
                $existingLab = $this->labModel->findForImport((string)$parsedCampus, $labName);
                if ($existingLab && $this->labModel->labWriteDestinationInScope(
                        (string)$parsedCampus, $labName, $existingLab)) {
                    continue;
                }
                $scopeSkipped++;
                $noteSkip(trim((string)$parsedCampus . ' — ' . $labName, ' —'), 0, 'out_of_scope');
                $scopeSkippedCampuses[(string)$parsedCampus] =
                    (int)($scopeSkippedCampuses[(string)$parsedCampus] ?? 0) + 1;
                unset($parsed[$parsedCampus][$parsedLabName]);
            }
            if (($parsed[$parsedCampus] ?? []) === []) {
                unset($parsed[$parsedCampus]);
            }
        }
        if ($scopeSkipped > 0) {
            $skipped += $scopeSkipped;
            // إحصائيات الورقة تعكس الباقي بعد حذف برا النطاق
            $statsSeenCampus = [];
            foreach ($sheetStats as $i => $st) {
                $stCampus = $this->normalizeImportCampus((string)($st['campus'] ?? ''));
                if (!isset($scopeSkippedCampuses[$stCampus])) {
                    continue;
                }
                if (isset($statsSeenCampus[$stCampus])) {
                    $sheetStats[$i]['labs'] = 0;
                    $sheetStats[$i]['groups'] = 0;
                    $sheetStats[$i]['devices'] = 0;
                    $sheetStats[$i]['monitors'] = 0;
                    continue;
                }
                $statsSeenCampus[$stCampus] = true;
                $remainingGroups = $remainingDevices = $remainingMonitors = 0;
                foreach (($parsed[$stCampus] ?? []) as $gs) {
                    $remainingGroups += count($gs);
                    foreach ($gs as $g) {
                        $remainingDevices  += (int)($g['device_count'] ?? 0);
                        $remainingMonitors += (int)($g['monitor_count'] ?? 0);
                    }
                }
                $sheetStats[$i]['skipped'] = (int)($sheetStats[$i]['skipped'] ?? 0)
                    + (int)($scopeSkippedCampuses[$stCampus] ?? 0);
                $sheetStats[$i]['labs'] = count($parsed[$stCampus] ?? []);
                $sheetStats[$i]['groups'] = $remainingGroups;
                $sheetStats[$i]['devices'] = $remainingDevices;
                $sheetStats[$i]['monitors'] = $remainingMonitors;
            }
        }
        // أنواع غير مستخدمة من ورقة برا النطاق لا تدخل الكتالوج بصلاحية مقيدة
        $unusedBefore = count($unusedTypes);
        foreach ($unusedTypes as $g) {
            if (!$this->labModel->campusInCurrentScope((string)($g['_campus'] ?? ''))) {
                $noteSkip(trim((string)($g['_campus'] ?? '') . ' — '
                    . (string)($g['device_type'] ?? ''), ' —'), 0, 'out_of_scope');
            }
        }
        $unusedTypes = array_values(array_filter($unusedTypes,
            fn($g) => $this->labModel->campusInCurrentScope((string)($g['_campus'] ?? ''))));
        $skipped += $unusedBefore - count($unusedTypes);

        if ($parsed === [] && $unusedTypes === []) {
            flash('labs_msg', t('msg_labs_import_empty'), 'alert alert-warning');
            redirect(url('labs/index'));
            return;
        }

        // حساب الإنشاء/التحديث مقارنة بالموجود
        $newLabs = $updLabs = $newGroups = $updGroups = $devices = $monitors = 0;
        $claimedAdoptions = [];
        foreach ($parsed as $campus => $labs) {
            foreach ($labs as $labName => $groups) {
                $existing = $this->labModel->findForImport($campus, $labName);
                // معمل بلا مبنى يُتبنّى مرة واحدة بالملف: نفس الاسم
                // بمبنى ثانٍ بالملف نفسه معمل جديد، لا تحديث ثانٍ لنفس
                // المعمل (المعاينة تطابق الاعتماد)
                if ($existing && trim((string)($existing->name ?? '')) !== (string)$labName) {
                    if (isset($claimedAdoptions[(int)$existing->id])) {
                        $existing = null;
                    } else {
                        $claimedAdoptions[(int)$existing->id] = true;
                    }
                }
                if ($existing) {
                    $updLabs++;
                    $hashes = array_map(fn($g) => (string)$g->spec_hash, $this->labModel->getGroups((int)$existing->id));
                } else {
                    $newLabs++;
                    $hashes = [];
                }
                foreach ($groups as $g) {
                    if (in_array(Lab::specHash($g), $hashes, true)) {
                        $updGroups++;
                    } else {
                        $newGroups++;
                    }
                    $devices  += (int)$g['device_count'];
                    $monitors += (int)$g['monitor_count'];
                }
            }
        }

        $_SESSION['labs_import_preview'] = [
            'file_name' => $fileName,
            'parsed'    => $parsed,
            'unused_types' => $unusedTypes,
            'sheets'    => $sheetStats,
            'skipped_details' => $skippedDetails,
            'stats'     => [
                'new_labs' => $newLabs, 'upd_labs' => $updLabs,
                'new_groups' => $newGroups, 'upd_groups' => $updGroups,
                'devices' => $devices, 'monitors' => $monitors, 'skipped' => $skipped,
            ],
        ];
        if ($hiddenSkipped > 0) {
            flash('labs_msg', t('msg_xlsx_hidden_sheets_skipped', ['count' => $hiddenSkipped]),
                'alert alert-warning');
        }
        redirect(url('labs/index') . '#labs-import-preview');
    }

    public function importCommit()
    {
        if (function_exists('requireCan')) {
            requireCan('labs.create', 'labs/index');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('labs/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('labs/index'));
        }
        $preview = $_SESSION['labs_import_preview'] ?? null;
        if (!$preview || (empty($preview['parsed']) && empty($preview['unused_types']))) {
            flash('labs_msg', t('msg_labs_import_no_preview'), 'alert alert-warning');
            redirect(url('labs/index'));
            return;
        }
        $labsDone = $groupsDone = 0;
        $specCache = [];
        $claimedAdoptions = [];
        foreach ((array)($preview['parsed'] ?? []) as $campus => $labs) {
            // جلسات معاينة قديمة قد تحمل «بدون مقر» كمقر: لا نزرعه حقيقياً
            $campus = $this->normalizeImportCampus((string)$campus);
            foreach ($labs as $labName => $groups) {
                // جلسة معاينة قديمة قد تحمل «مبنى G - F1-8»؛ نوحّدها
                // قبل المطابقة والإنشاء حتى ترجع للمعمل القائم نفسه.
                $labName = Lab::canonicalName((string)$labName);
                $existing = $this->labModel->findForImport((string)$campus, (string)$labName);
                if ($existing && trim((string)($existing->name ?? '')) !== $labName) {
                    if (isset($claimedAdoptions[(int)$existing->id])) {
                        $existing = null;
                    } else {
                        $claimedAdoptions[(int)$existing->id] = true;
                    }
                }
                // وجهة بدقة المبنى عند الاعتماد بعد، لا بالمعاينة بس
                if (!$this->labModel->labWriteDestinationInScope((string)$campus, $labName, $existing)) {
                    continue;
                }
                if ($existing && !$this->labModel->labInCurrentScope($existing)) {
                    continue;
                }
                $labId = $existing
                    ? (int)$existing->id
                    : $this->labModel->create(['name' => $labName, 'campus' => $campus]);
                // معمل متبنّى كان بلا مبنى: يُعاد تسميته ببادئة مبناه
                // قبل مزامنة الموقع فينتقل تحت مبناه بمعرفه ومجموعاته،
                // بدل بقائه تحت «دون مبنى» وإنشاء نسخة مكررة بجانبه.
                if ($existing && trim((string)($existing->name ?? '')) !== $labName) {
                    $this->labModel->renameForImport($labId, $labName);
                }
                $this->labModel->syncLocation($labId, class_exists('Location') && Location::canMaintainBuildingTree());
                $labsDone++;
                foreach ($groups as $g) {
                    // كتالوج المواصفات: إيجاد/إنشاء مدخل من نوع الجهاز ومواصفات الصف
                    $cacheKey = md5(json_encode([
                        $g['device_type'] ?? '', $g['cpu'] ?? '', $g['gpu'] ?? '', $g['ram'] ?? '',
                        $g['storage'] ?? '', $g['psu'] ?? '', $g['os'] ?? '', $g['network'] ?? '',
                    ], JSON_UNESCAPED_UNICODE));
                    if (!array_key_exists($cacheKey, $specCache)) {
                        $resolved = $this->resolveGroupSpec(is_array($g) ? $g : []);
                        $specCache[$cacheKey] = (int)($resolved['spec_id'] ?? 0);
                    }
                    if ($specCache[$cacheKey] > 0) {
                        $g['spec_id'] = $specCache[$cacheKey];
                    }
                    // upsert ببصمة المواصفات: تحديث الأعداد والحالات دون تكرار
                    $groupId = $this->labModel->addGroup($labId, $g);
                    $this->linkGroupSpec((int)$groupId, is_array($g) ? $g : []);
                    $groupsDone++;
                }
            }
        }
        // أنواع غير مستخدمة: تنحفظ بالكتالوج بس، بدون إلحاقها بمعمل
        $unusedDone = 0;
        foreach ((array)($preview['unused_types'] ?? []) as $g) {
            if (!is_array($g)
                || !$this->labModel->campusInCurrentScope((string)($g['_campus'] ?? ''))) {
                continue;
            }
            unset($g['_campus']);
            $resolved = $this->resolveGroupSpec($g);
            if ((int)($resolved['spec_id'] ?? 0) > 0) {
                $unusedDone++;
            }
        }
        unset($_SESSION['labs_import_preview']);
        // شبكة أمان: أي مجموعة لم تُربط أثناء الاستيراد تُنشأ بطاقتها الآن
        $this->backfillSpecs();
        $this->log('import', null, (string)($preview['file_name'] ?? ''),
            "استورد معامل من ملف Excel وزامنها مع المواقع: {$labsDone} معمل، {$groupsDone} مجموعة أجهزة"
            . ($unusedDone > 0 ? "، {$unusedDone} نوع غير مستخدم بالكتالوج" : ''));
        flash('labs_msg', t('msg_labs_import_done', ['labs' => $labsDone, 'groups' => $groupsDone]));
        redirect(url('labs/index'));
    }

    public function importClear()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('labs/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('labs/index'));
        }
        unset($_SESSION['labs_import_preview']);
        redirect(url('labs/index'));
    }
}
