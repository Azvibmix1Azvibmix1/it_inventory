<?php

if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}
if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
    require_once APPROOT . '/models/DeviceSpec.php';
}

class ImportController extends Controller
{
    private $db;
    private $assetModel;
    private $locationModel;
    private $parseError = '';
    /** أوراق مخفية تخطاها القارئ بآخر ملف (لا تُستورد) */
    private $hiddenSheetsSkipped = 0;
    /** بنية أوراق الملف الأخير المقروء: [['name'=>..., 'headers'=>[...]], ...] لكشف ملفات المعامل */
    private $sheetMeta = [];

    /** حقول مواصفات الجهاز القابلة للاستيراد وربطها بكتالوج المواصفات */
    private const SPEC_FIELDS = ['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'];

    public function __construct()
    {
        if (function_exists('requireCan')) {
            requireCan('import.view', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('import.view', 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        }

        $this->db            = new Database();
        $this->assetModel    = $this->model('Asset');
        $this->locationModel = $this->model('Location');
    }

    /**
     * جلب المواقع المسموح بها للدور الحالي حسب نطاق المواقع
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

    /** استدعاء آمن لكتالوج المواصفات: غيابه أو أي خطأ لا يكسر الاستيراد */
    private function specCall(string $method, array $args = [])
    {
        try {
            if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
                require_once APPROOT . '/models/DeviceSpec.php';
            }
            if (!class_exists('DeviceSpec') || !method_exists('DeviceSpec', $method)) {
                return null;
            }
            try {
                $model = new DeviceSpec();
                return $model->$method(...$args);
            } catch (Throwable $e) {
                return DeviceSpec::$method(...$args);
            }
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * كتابة spec_id ومواصفات التجاوز على الأصل بعد إدخاله،
     * فقط للأعمدة الموجودة فعلاً في جدول assets.
     */
    private function applyAssetSpecs(int $assetId, array $specData): void
    {
        static $assetColumns = null;
        try {
            $data = [];
            foreach (array_merge(['spec_id'], self::SPEC_FIELDS) as $f) {
                if (!array_key_exists($f, $specData)) {
                    continue;
                }
                if ($f === 'spec_id') {
                    if ((int)$specData[$f] > 0) {
                        $data[$f] = (int)$specData[$f];
                    }
                } elseif (trim((string)$specData[$f]) !== '') {
                    $v = trim((string)$specData[$f]);
                    if (class_exists('DeviceSpec')) {
                        $v = DeviceSpec::normalizeField($f, $v);
                    }
                    $data[$f] = mb_substr($v, 0, 190);
                }
            }
            if ($assetId <= 0 || $data === []) {
                return;
            }
            if ($assetColumns === null) {
                $assetColumns = [];
                $this->db->query("SHOW COLUMNS FROM `assets`");
                foreach ($this->db->resultSet() ?: [] as $col) {
                    $assetColumns[] = (string)($col->Field ?? '');
                }
            }
            $data = array_intersect_key($data, array_flip($assetColumns));
            if ($data === []) {
                return;
            }
            $sets = implode(', ', array_map(fn($f) => "`{$f}` = :{$f}", array_keys($data)));
            $this->db->query("UPDATE `assets` SET {$sets} WHERE id = :id");
            foreach ($data as $f => $v) {
                $this->db->bind(':' . $f, $v);
            }
            $this->db->bind(':id', $assetId);
            $this->db->execute();
        } catch (Throwable $e) {
            // المواصفات إثراء اختياري: لا نفشل الاستيراد بسببها
        }
    }

    public function assets()
    {
        $locations = $this->getScopedLocations();
        $preview   = $_SESSION['import_assets_preview'] ?? null;
        $mapping   = $_SESSION['import_assets_mapping'] ?? null;

        $this->view('import/assets', [
            'locations' => $locations,
            'preview'   => $preview,
            'mapping'   => $mapping,
            'fields'    => self::importFields(),
            'templates' => $this->mappingTemplates(),
        ]);
    }

    /**
     * تحميل قالب CSV/Excel جاهز للتعبئة
     */
    public function template()
    {
        // نفس العناوين والترتيب والصفين التجريبيين كما كانا، لكن
        // XLSX حقيقي حتى تفتح الأعمدة سليمة بأي لغة Excel، وCSV
        // احتياطي بفاصلة منقوطة (يكتشفها قارئ الاستيراد) وبدون
        // سطر sep=; حتى يبقى صف العناوين أول سطر عند إعادة الرفع.
        $rows = [
        [
            'type',
            'brand',
            'model',
            'serial_no',
            'mac_address',
            'host_name',
            'location',
            'status',
            'purchase_date',
            'warranty_expiry',
            'cpu',
            'gpu',
            'ram',
            'storage',
            'psu',
            'os',
            'network',
            'notes',
        ],
        [
            'Desktop',
            'Dell',
            'OptiPlex 7090',
            'SN-2026-001',
            'AA-BB-CC-11-22-33',
            'LAB1-PC01',
            'معمل الحاسب 1',
            'Active',
            '2026-01-15',
            '2029-01-15',
            'Intel Core i7-12700',
            'NVIDIA RTX 3060',
            '16GB',
            '512GB SSD',
            '500W',
            'Windows 11 Pro',
            'Gigabit Ethernet',
            'دفعة المعامل الجديدة',
        ],
        [
            'Laptop',
            'HP',
            'ProBook 450 G10',
            'SN-2026-002',
            '',
            'IT-LAP02',
            '',
            'Active',
            '2026-02-01',
            '2028-02-01',
            'Intel Core i5-1235U',
            'Intel Iris Xe',
            '16GB',
            '512GB SSD',
            '',
            'Windows 11 Pro',
            'Wi-Fi 6',
            '',
        ],
        ];
        $sheets = [[
            'name'   => 'Assets import',
            'rows'   => $rows,
            'widths' => [14, 14, 20, 18, 20, 16, 22, 12, 16, 16, 24, 24, 12, 16, 12, 20, 20, 30],
        ]];
        // عناوين القالب إنجليزية بحقول الاستيراد، فالورقة LTR مثل ترتيبها
        $xlsx = ExcelExport::build($sheets, false);
        ExcelExport::send($xlsx, $sheets, 'assets_import_template', $rows, false);
    }

    /**
     * قراءة الملف المرفوع وفحص التكرار ونطاق المواقع وعرض المعاينة
     */
    public function preview()
    {
        if (function_exists('requireCan')) {
            requireCan('import.create', 'import/assets');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('import/assets'));
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf(url('import/assets'));
        }

        if (empty($_FILES['import_file']['tmp_name']) || !is_uploaded_file($_FILES['import_file']['tmp_name'])) {
            flash('import_msg', t('msg_import_choose_file'), 'alert alert-danger');
            redirect(url('import/assets'));
            return;
        }

        if ((int)($_FILES['import_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || (int)($_FILES['import_file']['size'] ?? 0) > 10 * 1024 * 1024) {
            flash('import_msg', t('msg_import_too_large'), 'alert alert-danger');
            redirect(url('import/assets'));
            return;
        }
        $fileName   = (string)($_FILES['import_file']['name'] ?? '');
        $tmpPath    = (string)$_FILES['import_file']['tmp_name'];
        $ext        = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $defaultLoc = (int)($_POST['default_location_id'] ?? 0);

        if (!in_array($ext, ['csv', 'xlsx', 'xls'], true)) {
            flash('import_msg', t('msg_import_unsupported_format'), 'alert alert-danger');
            redirect(url('import/assets'));
            return;
        }

        $rawRows = $this->parseSpreadsheetFile($tmpPath, $ext);
        if ($this->parseError === 'truncated' || count($rawRows) < 2) {
            $msgKey = 'msg_import_empty_file';
            if ($this->parseError === 'truncated') {
                // ملف أكبر من حدود القراءة: رفض واضح بدل استيراد جزئي صامت
                $msgKey = 'msg_xlsx_truncated';
            } elseif ($this->parseError === 'xls_needs_vendor') {
                $msgKey = 'msg_import_xls_needs_vendor';
            } elseif ($this->parseError === 'needs_zip') {
                $msgKey = 'msg_xlsx_needs_zip';
            } elseif ($this->parseError === 'unreadable') {
                $msgKey = 'msg_import_unreadable_file';
            }
            flash('import_msg', t($msgKey), 'alert alert-warning');
            redirect(url('import/assets'));
            return;
        }

        // حماية من المحتوى الثنائي (ملف تالف أو صيغة مقنّعة) قبل خطوة المطابقة
        if ($this->looksBinary((array)$rawRows[0])) {
            flash('import_msg', t('msg_import_unreadable_file'), 'alert alert-danger');
            redirect(url('import/assets'));
            return;
        }

        // حدود أمان لحفظ الصفوف الخام في الجلسة أثناء خطوة المطابقة
        if (count($rawRows) > 2001 || count((array)$rawRows[0]) > 30) {
            flash('import_msg', t('msg_import_too_large'), 'alert alert-danger');
            redirect(url('import/assets'));
            return;
        }
        $rawRows = array_map(fn($r) => array_map(
            fn($v) => mb_substr(trim((string)$v), 0, 500),
            array_values((array)$r)
        ), $rawRows);

        if ($this->hiddenSheetsSkipped > 0) {
            flash('import_msg', t('msg_xlsx_hidden_sheets_skipped',
                ['count' => $this->hiddenSheetsSkipped]), 'alert alert-warning');
        }
        $headersRaw = array_map(fn($h) => trim((string)$h), (array)$rawRows[0]);
        $labDetect  = $this->detectLabFile($headersRaw);
        $signature  = $this->headerSignature($headersRaw);
        $templates  = $this->mappingTemplates();

        // قالب محفوظ بنفس توقيع العناوين: تطبيق تلقائي وتخطي خطوة المطابقة
        if (isset($templates[$signature]['mapping']) && is_array($templates[$signature]['mapping'])) {
            $saved = [];
            foreach ($headersRaw as $i => $h) {
                $f = (string)($templates[$signature]['mapping'][$i] ?? '');
                $saved[$i] = in_array($f, self::importFields(), true) ? $f : '';
            }
            if ($this->mappingIsValid($saved, false)) {
                $this->buildPreview($rawRows, $saved, $fileName, $defaultLoc, $labDetect);
                redirect(url('import/assets'));
                return;
            }
        }

        $guesses = $this->guessMapping($rawRows);
        $mapping = [];
        $confident = true;
        $seenFields = [];
        foreach ($guesses as $i => $g) {
            $mapping[$i] = $g['field'];
            if ($headersRaw[$i] !== '' && $g['score'] < 80) $confident = false;
            if ($g['field'] !== '') {
                if (isset($seenFields[$g['field']])) $confident = false;
                $seenFields[$g['field']] = true;
            }
        }
        if (!isset($seenFields['type'])) $confident = false;

        // ملف مطابق للقالب/واضح الأعمدة: نفس السلوك القديم مباشرة للمعاينة
        if ($confident) {
            $this->buildPreview($rawRows, $mapping, $fileName, $defaultLoc, $labDetect);
            redirect(url('import/assets'));
            return;
        }

        unset($_SESSION['import_assets_preview']);
        $_SESSION['import_assets_mapping'] = [
            'file_name'          => $fileName,
            'default_location_id'=> $defaultLoc,
            'headers'            => $headersRaw,
            'guesses'            => $guesses,
            'signature'          => $signature,
            'lab_detected'       => !empty($labDetect['detected']),
            'lab_sheets'         => (int)($labDetect['sheets'] ?? 1),
            'rows'               => $rawRows,
        ];
        redirect(url('import/assets'));
    }

    private function buildPreview(array $rawRows, array $mapping, string $fileName, int $defaultLoc, array $labDetect = []): void
    {
        // نطاق المواقع المسموح به للدور الحالي
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        $cleanAllowedLocs = is_array($allowedLocs)
            ? array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)))
            : null;

        // تجهيز خريطة المواقع (بالاسم أو ID)
        $locationsAll = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];
        $locById      = [];
        $locByName    = [];
        $locNameAmbiguous = [];
        foreach ($locationsAll as $l) {
            $lid = (int)$l->id;
            $ar  = mb_strtolower(trim((string)($l->name_ar ?? '')));
            $en  = mb_strtolower(trim((string)($l->name_en ?? ($l->name ?? ''))));
            $locById[$lid] = (string)($l->name_ar ?? $l->name_en ?? "موقع #{$lid}");
            foreach (array_unique(array_filter([$ar, $en])) as $nameKey) {
                // اسم موقع مكرر لأكثر من موقع: لا نخمن أيهم المقصود
                if (isset($locByName[$nameKey]) && $locByName[$nameKey] !== $lid) {
                    $locNameAmbiguous[$nameKey] = true;
                } else {
                    $locByName[$nameKey] = $lid;
                }
            }
        }

        // جلب الأرقام التسلسلية والماك الموجودة مسبقاً في قاعدة البيانات
        $existingSerials = [];
        $existingMacs    = [];
        try {
            $this->db->query("SELECT serial_no, mac_address FROM assets");
            foreach ($this->db->resultSet() ?: [] as $ex) {
                $s = mb_strtolower(trim((string)($ex->serial_no ?? '')));
                $m = strtoupper(trim((string)($ex->mac_address ?? '')));
                if ($s !== '') $existingSerials[$s] = true;
                if ($m !== '') $existingMacs[$m]    = true;
            }
        } catch (Throwable $e) {}

        // الموقع الافتراضي يجب أن يكون موجوداً وداخل نطاق المستخدم، وإلا يُتجاهل
        if ($defaultLoc > 0 && (!isset($locById[$defaultLoc])
            || (is_array($cleanAllowedLocs) && !in_array($defaultLoc, $cleanAllowedLocs, true)))) {
            $defaultLoc = 0;
        }

        $headers = $mapping;

        $seenSerialsInFile = [];
        $seenMacsInFile    = [];
        $parsedRows        = [];
        $validCount        = 0;
        $errorCount        = 0;

        for ($i = 1; $i < count($rawRows); $i++) {
            $r = $rawRows[$i];
            if (!is_array($r) || count(array_filter($r, fn($v) => trim((string)$v) !== '')) === 0) {
                continue; // تخطي الصفوف الفارغة تماماً
            }

            $assoc = [];
            foreach ($headers as $idx => $key) {
                if ($key !== '') {
                    $assoc[$key] = trim((string)($r[$idx] ?? ''));
                }
            }

            $type     = $assoc['type'] ?? '';
            $brand    = $assoc['brand'] ?? '';
            $model    = $assoc['model'] ?? '';
            $serial   = $assoc['serial_no'] ?? '';
            $rawMac   = $assoc['mac_address'] ?? '';
            $hostName = $assoc['host_name'] ?? '';
            $locInput = $assoc['location'] ?? '';
            $status   = ($assoc['status'] ?? '') !== '' ? $assoc['status'] : 'Active';
            $pDate    = $this->normalizeDate($assoc['purchase_date'] ?? '');
            $wDate    = $this->normalizeDate($assoc['warranty_expiry'] ?? '');
            $notes    = $assoc['notes'] ?? '';
            $specVals = [];
            foreach (self::SPEC_FIELDS as $sf) {
                $v = trim((string)($assoc[$sf] ?? ''));
                if ($v !== '' && class_exists('DeviceSpec')) {
                    $v = DeviceSpec::normalizeField($sf, $v);
                }
                $specVals[$sf] = mb_substr($v, 0, 190);
            }

            $mac = strtoupper(str_replace([' ', ':'], ['', '-'], $rawMac));

            // تحديد الموقع: موقع مكتوب بالملف ومو موجود/ملتبس = خطأ صف،
            // ولا يُستبدل بالموقع الافتراضي بصمت (الافتراضي للفارغ بس)
            $resolvedLocId = 0;
            $locUnknown = false;
            if ($locInput !== '') {
                if (ctype_digit($locInput) && isset($locById[(int)$locInput])) {
                    $resolvedLocId = (int)$locInput;
                } elseif (!isset($locNameAmbiguous[mb_strtolower($locInput)])) {
                    $resolvedLocId = $locByName[mb_strtolower($locInput)] ?? 0;
                }
                $locUnknown = $resolvedLocId <= 0;
            }
            $locFromFile = $resolvedLocId > 0;
            if (!$locUnknown && $resolvedLocId <= 0 && $defaultLoc > 0) {
                $resolvedLocId = $defaultLoc;
            }
            $resolvedLocName = $resolvedLocId > 0 ? ($locById[$resolvedLocId] ?? "موقع #{$resolvedLocId}") : 'مو محدد';

            // فحص صحة الصف والتكرار ونطاق المواقع
            $issues = [];
            if ($type === '') {
                $issues[] = t('msg_import_issue_type_required');
            }
            if ($locUnknown) {
                $issues[] = t('msg_import_issue_location_unknown', ['location' => $locInput]);
            } elseif ($resolvedLocId <= 0) {
                $issues[] = t('msg_import_issue_location_missing');
            } elseif (is_array($cleanAllowedLocs) && !in_array($resolvedLocId, $cleanAllowedLocs, true)) {
                $issues[] = t('msg_import_issue_location_scope');
            }

            if ($serial !== '') {
                $sKey = mb_strtolower($serial);
                if (isset($existingSerials[$sKey])) {
                    $issues[] = t('msg_import_issue_serial_exists');
                } elseif (isset($seenSerialsInFile[$sKey])) {
                    $issues[] = t('msg_import_issue_serial_duplicate_file');
                }
                $seenSerialsInFile[$sKey] = true;
            }

            if ($mac !== '') {
                if (!preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $mac)) {
                    $issues[] = t('msg_import_issue_mac_format');
                } elseif (isset($existingMacs[$mac])) {
                    $issues[] = t('msg_import_issue_mac_exists');
                } elseif (isset($seenMacsInFile[$mac])) {
                    $issues[] = t('msg_import_issue_mac_duplicate_file');
                }
                $seenMacsInFile[$mac] = true;
            }

            $isValid = empty($issues);
            if ($isValid) {
                $validCount++;
            } else {
                $errorCount++;
            }

            $parsedRows[] = [
                'row_num'         => $i + 1,
                'is_valid'        => $isValid,
                'issues'          => $issues,
                'type'            => $type,
                'brand'           => $brand,
                'model'           => $model,
                'serial_no'       => $serial,
                'mac_address'     => $mac,
                'host_name'       => $hostName,
                'location_id'     => $resolvedLocId,
                'location_name'   => $resolvedLocName,
                'location_from_file'    => $locFromFile,
                'location_unknown'      => $locUnknown,
                'location_input'        => $locInput,
                'location_from_default' => !$locFromFile && $resolvedLocId > 0,
                'status'          => $status,
                'purchase_date'   => $pDate,
                'warranty_expiry' => $wDate,
                'notes'           => $notes,
            ] + $specVals;
        }

        $_SESSION['import_assets_preview'] = [
            'file_name'          => $fileName,
            'valid_count'        => $validCount,
            'error_count'        => $errorCount,
            'default_location_id'=> $defaultLoc,
            'lab_detected'       => !empty($labDetect['detected']),
            'lab_sheets'         => (int)($labDetect['sheets'] ?? 1),
            'rows'               => $parsedRows,
        ];

        unset($_SESSION['import_assets_mapping']);
    }

    /**
     * اعتماد وحفظ الصفوف الصالحة فقط في قاعدة البيانات
     */
    public function commit()
    {
        if (function_exists('requireCan')) {
            requireCan('import.commit', 'import/assets');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('import/assets'));
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf(url('import/assets'));
        }

        $preview = $_SESSION['import_assets_preview'] ?? null;
        if (!$preview || empty($preview['rows'])) {
            flash('import_msg', t('msg_import_no_preview'), 'alert alert-warning');
            redirect(url('import/assets'));
            return;
        }

        // ملف معامل رُفع هنا بالغلط: لا اعتماد إلا بتأكيد صريح أنه أصول فردية
        if (!empty($preview['lab_detected']) && empty($_POST['lab_override'])) {
            flash('import_msg', t('msg_import_lab_blocked'), 'alert alert-warning');
            redirect(url('import/assets'));
            return;
        }

        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        $cleanAllowedLocs = is_array($allowedLocs)
            ? array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)))
            : null;

        $uid      = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        $inserted = 0;
        $specCache = [];

        // إعادة فحص وقت الاعتماد: المعاينة قد تكون قديمة، فجهاز أُدخل
        // بعدها بنفس السيريال/الماك أو موقع حُذف لا يدخل مكرراً بصمت.
        // Asset::add يفتح معاملة لكل صف على نفس الاتصال، فلا معاملة
        // شاملة هنا؛ البديل تقرير صف-بصف: الفاشل يبقى بالمعاينة بسبب
        // واضح والرسالة تقول كم دخل وكم ما دخل، مو «نجاح» جزئي صامت.
        $existingSerials = [];
        $existingMacs = [];
        try {
            $this->db->query("SELECT serial_no, mac_address FROM assets");
            foreach ($this->db->resultSet() ?: [] as $ex) {
                $sv = mb_strtolower(trim((string)($ex->serial_no ?? '')));
                $mv = strtoupper(str_replace([' ', ':'], ['', '-'],
                    trim((string)($ex->mac_address ?? ''))));
                if ($sv !== '') $existingSerials[$sv] = true;
                if ($mv !== '') $existingMacs[$mv] = true;
            }
        } catch (Throwable $e) {
            flash('import_msg', t('msg_import_commit_recheck_failed'), 'alert alert-danger');
            redirect(url('import/assets'));
            return;
        }
        $knownLocIds = [];
        foreach ((method_exists($this->locationModel, 'getAll')
            ? ($this->locationModel->getAll() ?: []) : []) as $l) {
            $knownLocIds[(int)($l->id ?? 0)] = true;
        }

        $remaining = [];   // صفوف ما دخلت: تبقى بالمعاينة بأسبابها
        $failed = 0;       // كانت صالحة بالمعاينة وما دخلت وقت الاعتماد
        $skippedInvalid = 0;
        $seenSerials = [];
        $seenMacs = [];

        foreach ($preview['rows'] as $row) {
            if (empty($row['is_valid'])) {
                $skippedInvalid++;
                $remaining[] = $row;
                continue;
            }

            $fail = static function (string $issue) use (&$row, &$remaining, &$failed): void {
                $row['is_valid'] = false;
                $row['issues'] = array_values(array_unique(array_merge(
                    (array)($row['issues'] ?? []), [$issue])));
                $remaining[] = $row;
                $failed++;
            };

            $locId = (int)($row['location_id'] ?? 0);
            if (!empty($row['location_unknown']) || $locId <= 0 || !isset($knownLocIds[$locId])) {
                $fail(t('msg_import_issue_location_missing'));
                continue;
            }
            if (is_array($cleanAllowedLocs) && !in_array($locId, $cleanAllowedLocs, true)) {
                $fail(t('msg_import_issue_location_scope'));
                continue;
            }
            if (trim((string)($row['type'] ?? '')) === '') {
                $fail(t('msg_import_issue_type_required'));
                continue;
            }
            $serialKey = mb_strtolower(trim((string)($row['serial_no'] ?? '')));
            if ($serialKey !== '' && isset($existingSerials[$serialKey])) {
                $fail(t('msg_import_issue_serial_exists'));
                continue;
            }
            if ($serialKey !== '' && isset($seenSerials[$serialKey])) {
                $fail(t('msg_import_issue_serial_duplicate_file'));
                continue;
            }
            $macKey = strtoupper(str_replace([' ', ':'], ['', '-'],
                trim((string)($row['mac_address'] ?? ''))));
            if ($macKey !== '' && !preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $macKey)) {
                $fail(t('msg_import_issue_mac_format'));
                continue;
            }
            if ($macKey !== '' && isset($existingMacs[$macKey])) {
                $fail(t('msg_import_issue_mac_exists'));
                continue;
            }
            if ($macKey !== '' && isset($seenMacs[$macKey])) {
                $fail(t('msg_import_issue_mac_duplicate_file'));
                continue;
            }
            if ($serialKey !== '') $seenSerials[$serialKey] = true;
            if ($macKey !== '') $seenMacs[$macKey] = true;

            // كتالوج المواصفات من الماركة/الموديل/النوع + مواصفات الصف (محمي بالكامل)
            $specVals = [];
            foreach (self::SPEC_FIELDS as $sf) {
                $v = trim((string)($row[$sf] ?? ''));
                if ($v !== '' && class_exists('DeviceSpec')) {
                    $v = DeviceSpec::normalizeField($sf, $v);
                }
                $v = mb_substr($v, 0, 190);
                if ($v !== '') {
                    $specVals[$sf] = $v;
                }
            }
            $specName = trim((string)($row['model'] ?? '')) !== ''
                ? trim((string)$row['model']) : trim((string)($row['type'] ?? ''));
            $specId = 0;
            if ($specName !== '') {
                $cacheKey = md5(json_encode([
                    $specName, $row['brand'] ?? '', $row['type'] ?? '', $specVals,
                ], JSON_UNESCAPED_UNICODE));
                if (!array_key_exists($cacheKey, $specCache)) {
                    $specCache[$cacheKey] = (int)($this->specCall('findOrCreate', [[
                        'name'  => $specName,
                        'model' => trim((string)($row['model'] ?? '')),
                        'brand' => trim((string)($row['brand'] ?? '')),
                        'type'  => trim((string)($row['type'] ?? '')),
                    ] + $specVals]) ?? 0);
                }
                $specId = $specCache[$cacheKey];
            }

            $tag = 'AST-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $payload = [
                'asset_tag'       => $tag,
                'type'            => $row['type'],
                'brand'           => $row['brand'],
                'model'           => $row['model'],
                'serial_no'       => $row['serial_no'],
                'mac_address'     => $row['mac_address'],
                'host_name'       => $row['host_name'],
                'location_id'     => $locId,
                'assigned_to'     => null,
                'status'          => $row['status'] ?: 'Active',
                'purchase_date'   => $row['purchase_date'] ?: null,
                'warranty_expiry' => $row['warranty_expiry'] ?: null,
                'notes'           => $row['notes'] !== '' ? $row['notes'] : null,
                'created_by'      => $uid,
            ];
            // أعمدة المواصفات تُضاف فقط عند وجود قيم، حتى لا تُصفّر بيانات الكتالوج
            if ($specId > 0) {
                $payload['spec_id'] = $specId;
            }
            $payload += $specVals;

            try {
                $newId = $this->assetModel->add($payload);
                if ($newId) {
                    $inserted++;
                    if ($serialKey !== '') $existingSerials[$serialKey] = true;
                    if ($macKey !== '') $existingMacs[$macKey] = true;
                    if (!is_bool($newId) && is_numeric($newId)) {
                        $this->applyAssetSpecs((int)$newId, $payload);
                    }
                } else {
                    $fail(t('msg_import_issue_insert_failed'));
                }
            } catch (Throwable $e) {
                error_log('[ImportController::commit] row '
                    . (int)($row['row_num'] ?? 0) . ': ' . $e->getMessage());
                $fail(t('msg_import_issue_insert_failed'));
            }
        }

        if ($inserted > 0 && class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'assets',
                'action_type' => 'create',
                'item_id'     => 0,
                'item_name'   => 'استيراد أجهزة من Excel',
                'note'        => "استوردنا ({$inserted}) جهاز دفعة وحدة من الملف: " . ($preview['file_name'] ?? '')
                    . ($failed > 0 ? " — وما دخل {$failed} صف وقت الاعتماد" : '')
                    . ($skippedInvalid > 0 ? " — وتخطينا {$skippedInvalid} صف فيه أخطاء بالمعاينة" : ''),
            ]);
        }

        if ($remaining === []) {
            unset($_SESSION['import_assets_preview']);
            flash('import_msg', t('msg_import_done', ['count' => $inserted]), 'alert alert-success');
            redirect(url('assets/index'));
            return;
        }

        // ما دخل الكل: الصفوف الباقية تبقى بالمعاينة بأسبابها، والرسالة
        // بالأعداد كاملة بدل نجاح جزئي يبان كأنه نجاح تام
        $preview['rows'] = $remaining;
        $preview['valid_count'] = 0;
        $preview['error_count'] = count($remaining);
        $_SESSION['import_assets_preview'] = $preview;
        flash('import_msg', t('msg_import_done_partial', [
            'count'   => $inserted,
            'failed'  => $failed,
            'skipped' => $skippedInvalid,
        ]), $inserted > 0 ? 'alert alert-warning' : 'alert alert-danger');
        redirect(url('import/assets'));
    }

    /**
     * تطبيق موقع افتراضي من شاشة المعاينة على الصفوف التي لم يُحسم موقعها من الملف
     * (موقع مفقود/غير موجود، أو سبق تطبيق افتراضي عليها) وإعادة حساب الصلاحية.
     */
    public function applyDefaultLocation()
    {
        if (function_exists('requireCan')) {
            requireCan('import.create', 'import/assets');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('import/assets'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('import/assets'));
        }

        $preview = $_SESSION['import_assets_preview'] ?? null;
        if (!$preview || empty($preview['rows'])) {
            flash('import_msg', t('msg_import_no_preview'), 'alert alert-warning');
            redirect(url('import/assets'));
            return;
        }

        $locId   = (int)($_POST['default_location_id'] ?? 0);
        $locName = '';
        if ($locId > 0) {
            foreach ($this->getScopedLocations() as $loc) {
                if ((int)($loc->id ?? 0) === $locId) {
                    $locName = (string)($loc->name_ar ?? $loc->name_en ?? $loc->name ?? '');
                    break;
                }
            }
            if ($locName === '') {
                flash('import_msg', t('msg_import_default_location_invalid'), 'alert alert-danger');
                redirect(url('import/assets'));
                return;
            }
        }

        $locIssues = [t('msg_import_issue_location_missing'), t('msg_import_issue_location_scope')];
        $applied = 0;
        $valid = 0;
        foreach ($preview['rows'] as $i => $row) {
            // صفوف حُسم موقعها من الملف لا تُمس؛ الجلسات القديمة بلا علم تُعامل بحذر
            $fromFile = array_key_exists('location_from_file', $row)
                ? !empty($row['location_from_file'])
                : (int)($row['location_id'] ?? 0) > 0;
            // موقع مكتوب ومو معروف: الافتراضي ما يصلحه ولا يخفي الخطأ
            if (!$fromFile && empty($row['location_unknown'])) {
                $issues = array_values(array_diff((array)($row['issues'] ?? []), $locIssues));
                if ($locId > 0) {
                    $row['location_id'] = $locId;
                    $row['location_name'] = $locName;
                    $row['location_from_default'] = true;
                } else {
                    $row['location_id'] = 0;
                    $row['location_name'] = 'مو محدد';
                    $row['location_from_default'] = false;
                    $issues[] = t('msg_import_issue_location_missing');
                }
                $row['location_from_file'] = false;
                $row['issues'] = $issues;
                $applied++;
            }
            $row['is_valid'] = empty($row['issues']);
            if ($row['is_valid']) $valid++;
            $preview['rows'][$i] = $row;
        }
        $preview['valid_count'] = $valid;
        $preview['error_count'] = count($preview['rows']) - $valid;
        $preview['default_location_id'] = $locId;
        $_SESSION['import_assets_preview'] = $preview;

        flash('import_msg', t('msg_import_default_location_applied', ['count' => $applied]), 'alert alert-success');
        redirect(url('import/assets'));
    }

    /** تطبيع نص عربي/إنجليزي للمطابقة: همزات وتاء مربوطة وتشكيل وفواصل */
    private function normalizeDetectText(string $h): string
    {
        $h = $this->normalizeHeaderText($h);
        $h = str_replace(['إ', 'أ', 'آ', 'ة', 'ى', 'ـ'], ['ا', 'ا', 'ا', 'ه', 'ي', ''], $h);
        $h = preg_replace('/[\x{064B}-\x{0652}]/u', '', $h) ?? $h;
        return trim($h);
    }

    /**
     * كشف ملف حصر معامل رُفع لاستيراد الأصول بالغلط:
     * عمود معمل + عمود عدد أجهزة/شاشات، أو أوراق متعددة بأسماء مقرات
     * وعناوين معامل. ملف أصول فردية عادي (سيريال/ماك) لا يُكشف.
     * @return array{detected: bool, sheets: int}
     */
    private function detectLabFile(array $headersRaw): array
    {
        $sheets = $this->sheetMeta !== []
            ? $this->sheetMeta
            : [['name' => '', 'headers' => $headersRaw]];
        $sheetCount = count($sheets);

        $labSheets = $countSheets = $campusNames = 0;
        $anyLabCount = false;
        foreach ($sheets as $sheet) {
            $name = $this->normalizeDetectText((string)($sheet['name'] ?? ''));
            if ($name !== '' && preg_match('/(مقر|كليه|طالبات|طلاب|فرع|حرم|campus|branch|college)/u', $name)) {
                $campusNames++;
            }
            $hasLab = $hasCount = false;
            foreach ((array)($sheet['headers'] ?? []) as $h) {
                $n = $this->normalizeDetectText((string)$h);
                if ($n === '') continue;
                if (preg_match('/(معمل|مختبر|\blab\b|laboratory)/u', $n)) $hasLab = true;
                if (preg_match('/(عدد الاجهزه|العدد الاجهزه|عدد الاحهزه|عدد الاجهز|عدد الشاشات|العدد الشاشات|device count|devices count|quantity|\bqty\b)/u', $n)
                    || in_array($n, ['العدد', 'عدد', 'count'], true)) {
                    $hasCount = true;
                }
            }
            if ($hasLab) $labSheets++;
            if ($hasCount) $countSheets++;
            if ($hasLab && $hasCount) $anyLabCount = true;
        }

        $detected = $anyLabCount
            || ($sheetCount >= 2 && $labSheets >= 1 && $countSheets >= 1)
            || ($sheetCount >= 3 && $campusNames >= 2 && ($labSheets >= 1 || $countSheets >= 1));

        return ['detected' => $detected, 'sheets' => $sheetCount];
    }

    public function clear()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('import/assets'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('import/assets'));
        }
        unset($_SESSION['import_assets_preview'], $_SESSION['import_assets_mapping']);
        redirect(url('import/assets'));
    }

    public static function importFields(): array
    {
        return ['type','brand','model','serial_no','mac_address','host_name','location','status','purchase_date','warranty_expiry','cpu','gpu','ram','storage','psu','os','network','notes'];
    }

    /** اعتماد مطابقة الأعمدة المختارة يدوياً ثم بناء المعاينة */
    public function mapping()
    {
        if (function_exists('requireCan')) {
            requireCan('import.create', 'import/assets');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('import/assets'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('import/assets'));
        }
        $state = $_SESSION['import_assets_mapping'] ?? null;
        if (!$state || empty($state['rows']) || empty($state['headers'])) {
            flash('import_msg', t('msg_import_no_mapping'), 'alert alert-warning');
            redirect(url('import/assets'));
            return;
        }
        $posted  = is_array($_POST['mapping'] ?? null) ? $_POST['mapping'] : [];
        $mapping = [];
        foreach ((array)$state['headers'] as $i => $h) {
            $f = (string)($posted[$i] ?? '');
            $mapping[$i] = in_array($f, self::importFields(), true) ? $f : '';
        }
        if (!$this->mappingIsValid($mapping, true)) {
            flash('import_msg', t('msg_import_mapping_invalid'), 'alert alert-danger');
            redirect(url('import/assets'));
            return;
        }

        $templateName = mb_substr(trim((string)($_POST['template_name'] ?? '')), 0, 80);
        if ($templateName !== '') {
            $templates = $this->mappingTemplates();
            $templates[(string)$state['signature']] = [
                'name'    => $templateName,
                'headers' => array_values((array)$state['headers']),
                'mapping' => $mapping,
                'saved_at'=> date('Y-m-d H:i:s'),
            ];
            if (count($templates) > 30) {
                $templates = array_slice($templates, -30, null, true);
            }
            $this->saveMappingTemplates($templates);
            flash('import_msg', t('msg_import_template_saved', ['name' => $templateName]), 'alert alert-success');
        }

        $this->buildPreview(
            (array)$state['rows'],
            $mapping,
            (string)($state['file_name'] ?? ''),
            (int)($state['default_location_id'] ?? 0),
            ['detected' => !empty($state['lab_detected']), 'sheets' => (int)($state['lab_sheets'] ?? 1)]
        );
        redirect(url('import/assets'));
    }

    public function deleteMappingTemplate()
    {
        if (function_exists('requireCan')) {
            requireCan('import.create', 'import/assets');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('import/assets'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('import/assets'));
        }
        $sig = (string)($_POST['signature'] ?? '');
        $templates = $this->mappingTemplates();
        if ($sig !== '' && isset($templates[$sig])) {
            unset($templates[$sig]);
            $this->saveMappingTemplates($templates);
            flash('import_msg', t('msg_import_template_deleted'), 'alert alert-success');
        }
        redirect(url('import/assets'));
    }

    private function mappingIsValid(array $mapping, bool $requireType): bool
    {
        $seen = [];
        foreach ($mapping as $f) {
            if ($f === '') continue;
            if (!in_array($f, self::importFields(), true) || isset($seen[$f])) return false;
            $seen[$f] = true;
        }
        return !$requireType || isset($seen['type']);
    }

    private function headerSignature(array $headers): string
    {
        $norm = array_map(fn($h) => $this->normalizeHeaderText((string)$h), $headers);
        return sha1(implode('|', $norm));
    }

    private function mappingTemplates(): array
    {
        try {
            if (!class_exists('Setting') && defined('APPROOT') && is_file(APPROOT . '/models/Setting.php')) {
                require_once APPROOT . '/models/Setting.php';
            }
            $json = class_exists('Setting') ? Setting::get('import_mapping_templates', '{}') : '{}';
            $data = json_decode((string)$json, true);
            return is_array($data) ? $data : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    private function saveMappingTemplates(array $templates): void
    {
        try {
            if (!class_exists('Setting') && defined('APPROOT') && is_file(APPROOT . '/models/Setting.php')) {
                require_once APPROOT . '/models/Setting.php';
            }
            if (class_exists('Setting')) {
                (new Setting())->setMany([
                    'import_mapping_templates' => json_encode($templates, JSON_UNESCAPED_UNICODE),
                ]);
            }
        } catch (Throwable $e) {}
    }

    private function normalizeHeaderText(string $h): string
    {
        $h = mb_strtolower(trim($h));
        $h = str_replace(['_', '-', '/', '\\', '(', ')', ':', '.'], ' ', $h);
        $h = preg_replace('/\s+/u', ' ', $h) ?? $h;
        return trim($h);
    }

    /** تخمين حقل كل عمود من اسمه + شكل بياناته، مع درجة ثقة 0-100 */
    private function guessMapping(array $rawRows): array
    {
        $synonyms = [
            'type' => ['type','device type','category','asset type','النوع','نوع الجهاز','نوع','تصنيف','فئة','صنف'],
            'brand' => ['brand','manufacturer','vendor','make','الماركة','ماركة','الشركة','شركة','المصنع','مصنع','العلامة التجارية'],
            'model' => ['model','الموديل','موديل','الطراز','طراز'],
            'serial_no' => ['serial','serial no','serial number','s n','sn','asset tag','asset code','tag','الرقم التسلسلي','رقم تسلسلي','سيريال','السيريال','كود الأصل','رقم الأصل','رقم العهدة','الباركود','barcode'],
            'mac_address' => ['mac','mac address','الماك','ماك','عنوان الماك','العنوان الفيزيائي','physical address'],
            'host_name' => ['host','host name','hostname','device name','computer name','اسم الجهاز','اسم الحاسب','اسم الكمبيوتر','الهوست'],
            'location' => ['location','location id','room','building','place','الموقع','موقع','المكان','مكان','القاعة','قاعة','المبنى','مبنى','المعمل','المختبر','المكتب','الغرفة'],
            'status' => ['status','state','condition','الحالة','حالة','حالة الجهاز','الوضع'],
            'purchase_date' => ['purchase date','purchase','bought','تاريخ الشراء','الشراء','شراء','تاريخ الاستلام','الاستلام'],
            'warranty_expiry' => ['warranty expiry','warranty end','warranty','انتهاء الضمان','نهاية الضمان','الضمان','ضمان','تاريخ انتهاء الضمان'],
            'cpu' => ['cpu','processor','المعالج','معالج'],
            'gpu' => ['gpu','graphics card','graphics','video card','كرت الشاشة','كرت شاشة','بطاقة الرسوميات','كرت الرسوميات'],
            'ram' => ['ram','memory','الرام','الرامات','رام','الذاكرة العشوائية'],
            'storage' => ['storage','hdd','ssd','hard disk','hard drive','الذاكرة','التخزين','تخزين','الهارد','القرص الصلب','مساحة التخزين'],
            'psu' => ['psu','power supply','power','مزود الطاقة','الباور','باور سبلاي','مزود الطاقه'],
            'os' => ['os','operating system','windows','النظام','نظام التشغيل','الويندوز','ويندوز'],
            'network' => ['network','internet','الانترنت','الإنترنت','انترنت','الشبكة','شبكة','الاتصال بالانترنت'],
            'notes' => ['notes','note','description','remarks','comment','ملاحظات','ملاحظة','الوصف','وصف','بيان'],
        ];

        $headers = array_map(fn($h) => trim((string)$h), (array)($rawRows[0] ?? []));
        $samples = [];
        foreach ($headers as $i => $h) {
            $vals = [];
            for ($r = 1; $r < count($rawRows) && count($vals) < 30; $r++) {
                $v = trim((string)($rawRows[$r][$i] ?? ''));
                if ($v !== '') $vals[] = $v;
            }
            $samples[$i] = $vals;
        }

        $guesses = [];
        foreach ($headers as $i => $h) {
            $norm = $this->normalizeHeaderText($h);
            $scores = array_fill_keys(self::importFields(), 0);
            if ($norm !== '') {
                foreach ($synonyms as $field => $words) {
                    foreach ($words as $w) {
                        $nw = $this->normalizeHeaderText($w);
                        if ($norm === $nw) {
                            $scores[$field] = max($scores[$field], 100);
                        } elseif ((mb_strlen($nw) >= 4 && mb_strpos($norm, $nw) !== false)
                            || preg_match('/(^|\s)' . preg_quote($nw, '/') . '(\s|$)/u', $norm)) {
                            $scores[$field] = max($scores[$field], 80);
                        }
                    }
                }
            }
            // تعزيز من شكل البيانات
            $vals = $samples[$i];
            $n = max(1, count($vals));
            if ($vals) {
                $mac = $date = $serial = $status = 0;
                foreach ($vals as $v) {
                    if (preg_match('/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$/', $v)) $mac++;
                    if (preg_match('/^\d{4}[-\\/]\d{1,2}[-\\/]\d{1,2}$/', $v) || preg_match('/^\d{1,2}[-\\/]\d{1,2}[-\\/]\d{2,4}$/', $v)) $date++;
                    if (preg_match('/^[A-Za-z0-9][A-Za-z0-9\-_]{4,}$/', $v) && preg_match('/\d/', $v)) $serial++;
                    if (preg_match('/^(active|inactive|maintenance|disposed|نشط|صيانة|مستبعد|معطل|متاح|قيد الاستخدام)$/iu', $v)) $status++;
                }
                if ($mac / $n >= 0.6) $scores['mac_address'] = max($scores['mac_address'], 95);
                if ($status / $n >= 0.6) $scores['status'] = max($scores['status'], 85);
                if ($date / $n >= 0.7) {
                    // تاريخ بدون اسم واضح: لا نخمن شراء/ضمان بثقة عالية
                    $scores['purchase_date'] = max($scores['purchase_date'], 55);
                    $scores['warranty_expiry'] = max($scores['warranty_expiry'], 55);
                }
                if ($serial / $n >= 0.8 && $mac / $n < 0.3) {
                    $scores['serial_no'] = max($scores['serial_no'], 60);
                }
            }
            arsort($scores);
            $bestField = (string)array_key_first($scores);
            $bestScore = (int)($scores[$bestField] ?? 0);
            $guesses[$i] = [
                'field'   => $bestScore >= 50 ? $bestField : '',
                'score'   => $bestScore,
                'samples' => array_slice($vals, 0, 3),
            ];
        }

        // حل التعارض: الحقل الواحد لأعلى درجة، والباقي يرجع تجاهل
        $byField = [];
        foreach ($guesses as $i => $g) {
            if ($g['field'] !== '') $byField[$g['field']][] = $i;
        }
        foreach ($byField as $field => $idxs) {
            if (count($idxs) < 2) continue;
            usort($idxs, fn($a, $b) => $guesses[$b]['score'] <=> $guesses[$a]['score']);
            foreach (array_slice($idxs, 1) as $i) {
                $guesses[$i]['field'] = '';
                $guesses[$i]['score'] = min($guesses[$i]['score'], 79);
            }
        }
        return $guesses;
    }

    private function parseSpreadsheetFile(string $path, string $ext): array
    {
        $this->parseError = '';
        $this->sheetMeta  = [];
        $this->hiddenSheetsSkipped = 0;

        if (in_array($ext, ['xlsx', 'xls'], true)) {
            // استخدام PhpSpreadsheet إن وجدت لملفات xlsx / xls
            $autoload = APPROOT . '/../vendor/autoload.php';
            if (is_file($autoload)) {
                require_once $autoload;
                if (class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
                    try {
                        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
                        // الأوراق المخفية لا تُستورد: النشطة إن ظهرت، وإلا أول ظاهرة
                        $sheet = $spreadsheet->getActiveSheet();
                        if ($sheet->getSheetState() !== \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_VISIBLE) {
                            $sheet = null;
                            foreach ($spreadsheet->getAllSheets() as $candidate) {
                                if ($candidate->getSheetState() === \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_VISIBLE) {
                                    $sheet = $candidate;
                                    break;
                                }
                            }
                            if ($sheet === null) {
                                $this->parseError = 'unreadable';
                                return [];
                            }
                        }
                        // بنية كل الأوراق الظاهرة لكشف ملفات المعامل متعددة الأوراق
                        foreach ($spreadsheet->getAllSheets() as $sh) {
                            if ($sh->getSheetState() !== \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_VISIBLE) {
                                $this->hiddenSheetsSkipped++;
                                continue;
                            }
                            $head = [];
                            foreach ((array)$sh->rangeToArray('A1:AD5', null, true, false) as $r) {
                                if (count(array_filter((array)$r, fn($v) => trim((string)$v) !== '')) > 0) {
                                    $head = array_map(fn($v) => trim((string)$v), (array)$r);
                                    break;
                                }
                            }
                            $this->sheetMeta[] = ['name' => (string)$sh->getTitle(), 'headers' => $head];
                        }
                        return $sheet->toArray(null, true, true, false);
                    } catch (Throwable $e) {
                        if ($ext === 'xls') {
                            $this->parseError = 'unreadable';
                            return [];
                        }
                        // xlsx: المكتبة فشلت (غالباً إضافة zip معطلة)
                        // نسقط للقارئ الأصلي تحت بدل إيقاف الاستيراد
                    }
                }
            }

            // بدون vendor: قارئ XLSX أصلي، وXLS القديم يحتاج المكتبة.
            // لا نقرأ الملفات الثنائية كـCSV أبداً حتى لا تظهر رموز تالفة.
            if ($ext === 'xls') {
                $this->parseError = 'xls_needs_vendor';
                return [];
            }
            $rows = $this->parseXlsxNative($path);
            if ($rows === [] && $this->parseError === '') {
                $this->parseError = 'unreadable';
            }
            return $rows;
        }

        // قراءة CSV (مع اكتشاف الفاصلة , أو ;)
        $rows = [];
        if (($handle = fopen($path, 'r')) !== false) {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                fclose($handle);
                return [];
            }
            // ملف ثنائي متنكر بصيغة csv (ZIP أو OLE قديم)
            if (str_starts_with($firstLine, "PK\x03\x04") || str_starts_with($firstLine, "\xD0\xCF\x11\xE0")) {
                fclose($handle);
                $this->parseError = 'unreadable';
                return [];
            }
            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
            $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';
            rewind($handle);

            while (($data = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                if (!empty($data[0])) {
                    $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$data[0]);
                }
                // ملفات CSV عربية قديمة بترميز Windows-1256
                foreach ($data as $i => $cell) {
                    $cell = (string)$cell;
                    if ($cell !== '' && !mb_check_encoding($cell, 'UTF-8')) {
                        $data[$i] = mb_convert_encoding($cell, 'UTF-8', 'Windows-1256');
                    }
                }
                $rows[] = $data;
            }
            fclose($handle);
        }
        if ($rows !== []) {
            $this->sheetMeta = [[
                'name'    => '',
                'headers' => array_map(fn($v) => trim((string)$v), (array)$rows[0]),
            ]];
        }
        return $rows;
    }

    /** هل تبدو العناوين محتوى ثنائياً تالفاً؟ */
    private function looksBinary(array $headers): bool
    {
        foreach ($headers as $h) {
            $h = (string)$h;
            if ($h === '') continue;
            if (str_contains($h, '[Content_Types]') || str_contains($h, "\0")) {
                return true;
            }
            // نسبة عالية من محارف التحكم أو علامات الاستبدال
            $len = mb_strlen($h);
            if ($len > 0) {
                $bad = preg_match_all('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFD}]/u', $h);
                if ($bad !== false && $bad / max(1, $len) > 0.2) {
                    return true;
                }
            }
        }
        return false;
    }

    private function parseXlsxNative(string $path): array
    {
        if (!class_exists('XlsxReader') && defined('APPROOT') && is_file(APPROOT . '/libraries/XlsxReader.php')) {
            require_once APPROOT . '/libraries/XlsxReader.php';
        }
        if (!class_exists('XlsxReader')) {
            return [];
        }
        if (method_exists('XlsxReader', 'readWorkbook')) {
            $wb = XlsxReader::readWorkbook($path);
            if (method_exists('XlsxReader', 'hiddenSheetsSkipped')) {
                $this->hiddenSheetsSkipped = XlsxReader::hiddenSheetsSkipped();
            }
            if (method_exists('XlsxReader', 'lastError')
                && XlsxReader::lastError() === 'truncated') {
                $this->parseError = 'truncated';
                return [];
            }
            if (($wb['sheets'] ?? []) === [] && method_exists('XlsxReader', 'lastError')
                && in_array(XlsxReader::lastError(), ['needs_zip', 'no_simplexml'], true)) {
                $this->parseError = 'needs_zip';
            }
            foreach ((array)($wb['sheets'] ?? []) as $name => $rows) {
                $this->sheetMeta[] = [
                    'name'    => (string)$name,
                    'headers' => array_map(fn($v) => trim((string)$v), (array)($rows[0] ?? [])),
                ];
            }
            $active = (string)($wb['active'] ?? '');
            if ($active !== '' && isset($wb['sheets'][$active])) {
                return (array)$wb['sheets'][$active];
            }
            $all = array_values((array)($wb['sheets'] ?? []));
            return $all[0] ?? [];
        }
        return XlsxReader::readActiveSheet($path);
    }

    private function normalizeHeader(string $h): string
    {
        $h = mb_strtolower(trim($h));
        $map = [
            'type'            => 'type',
            'النوع'           => 'type',
            'نوع الجهاز'      => 'type',
            'brand'           => 'brand',
            'الماركة'         => 'brand',
            'model'           => 'model',
            'الموديل'         => 'model',
            'serial'          => 'serial_no',
            'serial_no'       => 'serial_no',
            'الرقم التسلسلي'  => 'serial_no',
            'mac'             => 'mac_address',
            'mac_address'     => 'mac_address',
            'host'            => 'host_name',
            'host_name'       => 'host_name',
            'location'        => 'location',
            'location_id'     => 'location',
            'الموقع'          => 'location',
            'status'          => 'status',
            'الحالة'          => 'status',
            'purchase_date'   => 'purchase_date',
            'تاريخ الشراء'    => 'purchase_date',
            'warranty_expiry' => 'warranty_expiry',
            'انتهاء الضمان'   => 'warranty_expiry',
            'notes'           => 'notes',
            'سيريال'          => 'serial_no',
            'كود الأصل'       => 'serial_no',
            'asset tag'       => 'serial_no',
            'تصنيف'           => 'type',
            'الشركة'          => 'brand',
            'طراز'            => 'model',
            'اسم الجهاز'      => 'host_name',
            'القاعة'          => 'location',
            'المبنى'          => 'location',
            'الضمان'          => 'warranty_expiry',
            'الوصف'           => 'notes',
            'ملاحظات'         => 'notes',
            'cpu'             => 'cpu',
            'المعالج'         => 'cpu',
            'gpu'             => 'gpu',
            'كرت الشاشة'      => 'gpu',
            'ram'             => 'ram',
            'الرام'           => 'ram',
            'الرامات'         => 'ram',
            'storage'         => 'storage',
            'الذاكرة'         => 'storage',
            'التخزين'         => 'storage',
            'psu'             => 'psu',
            'مزود الطاقة'     => 'psu',
            'os'              => 'os',
            'النظام'          => 'os',
            'الويندوز'        => 'os',
            'network'         => 'network',
            'الانترنت'        => 'network',
            'الإنترنت'        => 'network',
            'الشبكة'          => 'network',
        ];
        return $map[$h] ?? '';
    }

    private function excelSerialToDate(float $serial): string
    {
        if ($serial <= 0) {
            return '';
        }
        $ts = strtotime('1899-12-30 +' . (int)floor($serial) . ' days');
        return $ts ? date('Y-m-d', $ts) : '';
    }

    private function normalizeDate(string $val): string
    {
        $val = trim($val);
        if ($val === '') return '';
        // رقم تسلسلي لتاريخ Excel وصل بدون تنسيق تاريخ
        if (is_numeric($val) && (float)$val > 20000 && (float)$val < 80000) {
            return $this->excelSerialToDate((float)$val);
        }
        $ts = strtotime($val);
        return $ts ? date('Y-m-d', $ts) : '';
    }
}