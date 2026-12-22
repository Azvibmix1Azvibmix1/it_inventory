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
    /** كل أوراق الملف الأخير الظاهرة بصفوفها: [['name'=>..., 'rows'=>[...]], ...] */
    private $workbookSheets = [];
    /** قفل اعتماد الاستيراد (GET_LOCK) لمنع الاعتماد المزدوج */
    private $commitLockName = null;
    private $commitLockHeld = false;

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
        // منتقي الأوراق: بيانات وصفية فقط بدون الصفوف نفسها
        $sheetPick = null;
        $sheetsState = $_SESSION['import_assets_sheets'] ?? null;
        if (is_array($sheetsState) && !empty($sheetsState['sheets'])) {
            $sheetPick = [
                'file_name'           => (string)($sheetsState['file_name'] ?? ''),
                'default_location_id' => (int)($sheetsState['default_location_id'] ?? 0),
                'sheets'              => array_map(fn($sh) => [
                    'name'       => (string)($sh['name'] ?? ''),
                    'row_count'  => (int)($sh['row_count'] ?? 0),
                    'total_rows' => (int)($sh['total_rows'] ?? 0),
                ], (array)$sheetsState['sheets']),
            ];
        }

        $this->view('import/assets', [
            'locations' => $locations,
            'preview'   => $preview,
            'mapping'   => $mapping,
            'sheet_pick'=> $sheetPick,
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
            'spec_name',
            'serial_no',
            'asset_tag',
            'mac_address',
            'host_name',
            'location',
            'status',
            'assigned_to',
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
            'OptiPlex 7090',
            'SN-2026-001',
            'AST-2026-001',
            'AA-BB-CC-11-22-33',
            'LAB1-PC01',
            'معمل الحاسب 1',
            'Active',
            '',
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
            'ProBook 450 G10',
            'SN-2026-002',
            'AST-2026-002',
            '',
            'IT-LAP02',
            '',
            'Active',
            '',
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
            'widths' => [14, 14, 20, 20, 18, 16, 20, 16, 22, 12, 24, 16, 16, 24, 24, 12, 16, 12, 20, 20, 30],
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
        // رفع جديد يلغي منتقي أوراق أي رفع سابق
        unset($_SESSION['import_assets_sheets']);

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

        // كل الأوراق الظاهرة بصفوفها (CSV ورقة واحدة)؛ الورقة «غير الفارغة»
        // فيها عناوين وصف بيانات واحد على الأقل فيه قيمة
        $allSheets = $this->workbookSheets !== []
            ? $this->workbookSheets
            : [['name' => '', 'rows' => $rawRows]];
        $nonEmpty = [];
        foreach ($allSheets as $sh) {
            $rows = $this->trimSheetRows((array)($sh['rows'] ?? []));
            $dataRows = 0;
            for ($i = 1; $i < count($rows); $i++) {
                if (count(array_filter((array)$rows[$i], fn($v) => trim((string)$v) !== '')) > 0) {
                    $dataRows++;
                }
            }
            $headerOk = isset($rows[0])
                && count(array_filter((array)$rows[0], fn($v) => trim((string)$v) !== '')) > 0;
            if ($headerOk && $dataRows >= 1) {
                $nonEmpty[] = [
                    'name'       => (string)($sh['name'] ?? ''),
                    'rows'       => $rows,
                    'row_count'  => $dataRows,
                    'total_rows' => count($rows),
                ];
            }
        }

        if ($this->parseError === 'truncated' || $nonEmpty === []) {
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

        // حماية من المحتوى الثنائي (ملف تالف أو صيغة مقنّعة) قبل أي خطوة
        foreach ($nonEmpty as $sh) {
            if ($this->looksBinary((array)$sh['rows'][0])) {
                flash('import_msg', t('msg_import_unreadable_file'), 'alert alert-danger');
                redirect(url('import/assets'));
                return;
            }
        }

        // حدود أمان لكل ورقة وللمجموع المحفوظ بالجلسة
        $totalStored = 0;
        foreach ($nonEmpty as $sh) {
            $totalStored += count($sh['rows']);
            if (count($sh['rows']) > 2001 || count((array)$sh['rows'][0]) > 30) {
                flash('import_msg', t('msg_import_too_large'), 'alert alert-danger');
                redirect(url('import/assets'));
                return;
            }
        }
        if ($totalStored > 6000) {
            flash('import_msg', t('msg_import_too_large'), 'alert alert-danger');
            redirect(url('import/assets'));
            return;
        }

        if ($this->hiddenSheetsSkipped > 0) {
            flash('import_msg', t('msg_xlsx_hidden_sheets_skipped',
                ['count' => $this->hiddenSheetsSkipped]), 'alert alert-warning');
        }
        $labDetect = $this->detectLabFile(
            array_map(fn($h) => trim((string)$h), (array)$nonEmpty[0]['rows'][0]));

        // أكثر من ورقة فيها بيانات: المستخدم يختار ورقة واحدة للاستيراد
        if (count($nonEmpty) > 1) {
            unset($_SESSION['import_assets_preview'], $_SESSION['import_assets_mapping'], $_SESSION['import_assets_sheets']);
            $_SESSION['import_assets_sheets'] = [
                'file_name'           => $fileName,
                'default_location_id' => $defaultLoc,
                'sheets'              => $nonEmpty,
                'lab_detected'        => !empty($labDetect['detected']),
                'lab_sheets'          => (int)($labDetect['sheets'] ?? count($nonEmpty)),
            ];
            redirect(url('import/assets'));
            return;
        }

        $this->proceedWithRows($nonEmpty[0]['rows'], $fileName, $defaultLoc, [
            'sheet_name'   => $nonEmpty[0]['name'],
            'sheets_total' => 1,
            'other_sheets' => [],
            'lab_detected' => !empty($labDetect['detected']),
            'lab_sheets'   => (int)($labDetect['sheets'] ?? 1),
        ]);
        redirect(url('import/assets'));
    }

    /** اختيار ورقة واحدة من ملف متعدد الأوراق ثم نفس مسار المعاينة/المطابقة */
    public function sheet()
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
        $state = $_SESSION['import_assets_sheets'] ?? null;
        $index = (int)($_POST['sheet_index'] ?? -1);
        if (!is_array($state) || empty($state['sheets'])
            || !isset($state['sheets'][$index]) || empty($state['sheets'][$index]['rows'])) {
            flash('import_msg', t('msg_import_no_mapping'), 'alert alert-warning');
            redirect(url('import/assets'));
            return;
        }
        $chosen = $state['sheets'][$index];
        $otherNames = [];
        foreach ((array)$state['sheets'] as $i => $sh) {
            if ((int)$i !== $index) {
                $otherNames[] = (string)($sh['name'] ?? '');
            }
        }
        $defaultLoc = isset($_POST['default_location_id'])
            ? (int)$_POST['default_location_id']
            : (int)($state['default_location_id'] ?? 0);
        unset($_SESSION['import_assets_sheets']);

        $this->proceedWithRows((array)$chosen['rows'],
            (string)($state['file_name'] ?? ''), $defaultLoc, [
                'sheet_name'   => (string)($chosen['name'] ?? ''),
                'sheets_total' => count((array)$state['sheets']),
                'other_sheets' => $otherNames,
                'lab_detected' => !empty($state['lab_detected']),
                'lab_sheets'   => (int)($state['lab_sheets'] ?? count((array)$state['sheets'])),
            ]);
        redirect(url('import/assets'));
    }

    /** قصّ الصفوف الفارغة من آخر الورقة وتطبيع الخلايا نصوصاً مقصوصة */
    private function trimSheetRows(array $rows): array
    {
        $rows = array_map(fn($r) => array_map(
            fn($v) => mb_substr(trim((string)$v), 0, 500),
            array_values((array)$r)
        ), array_values($rows));
        while ($rows !== []
            && count(array_filter((array)end($rows), fn($v) => trim((string)$v) !== '')) === 0) {
            array_pop($rows);
        }
        return $rows;
    }

    /**
     * مسار ما بعد اختيار الورقة: قالب محفوظ أو تخمين واثق => معاينة،
     * وإلا خطوة مطابقة الأعمدة. $sheetInfo يحمل اسم الورقة وباقي الأوراق
     * ونتيجة كشف ملفات المعامل.
     */
    private function proceedWithRows(array $rawRows, string $fileName, int $defaultLoc, array $sheetInfo = []): void
    {
        $rawRows = $this->trimSheetRows($rawRows);
        $headersRaw = array_map(fn($h) => trim((string)$h), (array)($rawRows[0] ?? []));
        $labDetect = [
            'detected' => !empty($sheetInfo['lab_detected']),
            'sheets'   => (int)($sheetInfo['lab_sheets'] ?? 1),
        ];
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
                $this->buildPreview($rawRows, $saved, $fileName, $defaultLoc, $labDetect, $sheetInfo);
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
            $this->buildPreview($rawRows, $mapping, $fileName, $defaultLoc, $labDetect, $sheetInfo);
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
            'sheet_name'         => (string)($sheetInfo['sheet_name'] ?? ''),
            'sheets_total'       => (int)($sheetInfo['sheets_total'] ?? 1),
            'other_sheets'       => array_values((array)($sheetInfo['other_sheets'] ?? [])),
            'rows'               => $rawRows,
        ];
    }

    private function buildPreview(array $rawRows, array $mapping, string $fileName, int $defaultLoc, array $labDetect = [], array $sheetInfo = []): void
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

        // الموجود بالنظام لمقارنات التكرار (سيريال/ماك/تاغ/مفاتيح بلا معرّف)
        $existing = $this->fetchExistingAssets();
        $users    = $this->fetchUsersForCustody();

        // الموقع الافتراضي يجب أن يكون موجوداً وداخل نطاق المستخدم، وإلا يُتجاهل
        if ($defaultLoc > 0 && (!isset($locById[$defaultLoc])
            || (is_array($cleanAllowedLocs) && !in_array($defaultLoc, $cleanAllowedLocs, true)))) {
            $defaultLoc = 0;
        }

        $headers = $mapping;

        $seenSerialsInFile = [];
        $seenMacsInFile    = [];
        $seenTagsInFile    = [];
        $seenKeysInFile    = [];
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

            $issues   = [];   // أخطاء مانعة
            $warnings = [];   // تنبيهات لا تمنع الاعتماد

            $type     = $assoc['type'] ?? '';
            $brand    = $assoc['brand'] ?? '';
            $model    = $assoc['model'] ?? '';
            $specName = $this->clearPlaceholder($assoc['spec_name'] ?? '', 'spec_name', $warnings);
            // الوهميات ليست معرّفات: تُفرَّغ بتنبيه بدل أن تتكرر كقيمة واحدة
            $serial   = $this->clearPlaceholder($assoc['serial_no'] ?? '', 'serial_no', $warnings);
            $assetTag = $this->clearPlaceholder($assoc['asset_tag'] ?? '', 'asset_tag', $warnings);
            $hostName = $this->clearPlaceholder($assoc['host_name'] ?? '', 'host_name', $warnings);
            $rawMac   = $assoc['mac_address'] ?? '';
            if ($rawMac !== '' && $this->isPlaceholderMac($rawMac)) {
                $warnings[] = t('msg_import_warn_placeholder_cleared', [
                    'field' => t('import_field_mac_address'), 'value' => $rawMac,
                ]);
                $rawMac = '';
            } else {
                $rawMac = $this->clearPlaceholder($rawMac, 'mac_address', $warnings);
            }
            $locInput = $this->clearPlaceholder($assoc['location'] ?? '', 'location', $warnings);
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

            // الحالة: ترجمة للمسمى الرسمي، والمجهولة خطأ مانع لا تمر بصمت
            $statusRaw = trim((string)($assoc['status'] ?? ''));
            if ($statusRaw !== '' && $this->isPlaceholderValue($statusRaw)) {
                $warnings[] = t('msg_import_warn_placeholder_cleared', [
                    'field' => t('import_field_status'), 'value' => $statusRaw,
                ]);
            }
            $status = $this->canonicalStatus($statusRaw);
            if ($status === null) {
                $issues[] = t('msg_import_issue_status_unknown', ['status' => $statusRaw]);
                $status = $statusRaw;
            }

            // التواريخ: تحليل صريح، وغير المفهوم خطأ مانع لا يُفرَّغ بصمت
            $pRaw = trim((string)($assoc['purchase_date'] ?? ''));
            $wRaw = trim((string)($assoc['warranty_expiry'] ?? ''));
            $pParsed = $this->parseImportDate($pRaw);
            $wParsed = $this->parseImportDate($wRaw);
            foreach ([['purchase_date', $pRaw, $pParsed], ['warranty_expiry', $wRaw, $wParsed]] as $dt) {
                if (!empty($dt[2]['placeholder'])) {
                    $warnings[] = t('msg_import_warn_placeholder_cleared', [
                        'field' => t('import_field_' . $dt[0]), 'value' => $dt[1],
                    ]);
                } elseif (empty($dt[2]['valid'])) {
                    $issues[] = t('msg_import_issue_date_invalid', [
                        'field' => t('import_field_' . $dt[0]), 'value' => $dt[1],
                    ]);
                }
            }
            $pDate = $pParsed['valid'] ? $pParsed['date'] : '';
            $wDate = $wParsed['valid'] ? $wParsed['date'] : '';
            if ($pDate !== '' && $wDate !== '' && $wDate < $pDate) {
                $warnings[] = t('msg_import_warn_warranty_before_purchase');
            }
            if ($pDate !== '' && $pDate > date('Y-m-d')) {
                $warnings[] = t('msg_import_warn_purchase_future');
            }

            // العهدة: بريد مطابق أو اسم فريد أو رقم مستخدم، وإلا خطأ مانع
            $custodyRaw = $this->clearPlaceholder($assoc['assigned_to'] ?? '', 'assigned_to', $warnings);
            $custodyId = null;
            $custodyLabel = '';
            if ($custodyRaw !== '') {
                $resolved = $this->resolveCustody($custodyRaw, $users);
                if ($resolved === null) {
                    $issues[] = t('msg_import_issue_custody_unknown', ['value' => $custodyRaw]);
                } else {
                    $custodyId = $resolved['id'];
                    $custodyLabel = $resolved['label'];
                }
            }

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
            $resolvedLocName = $resolvedLocId > 0 ? ($locById[$resolvedLocId] ?? "موقع #{$resolvedLocId}") : 'غير محدد';

            // فحص صحة الصف والتكرار ونطاق المواقع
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
                if (isset($existing['serials'][$sKey])) {
                    $issues[] = t('msg_import_issue_serial_exists');
                } elseif (isset($seenSerialsInFile[$sKey])) {
                    $issues[] = t('msg_import_issue_serial_duplicate_file');
                }
                $seenSerialsInFile[$sKey] = true;
            }

            if ($mac !== '') {
                if (!preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $mac)) {
                    $issues[] = t('msg_import_issue_mac_format');
                } elseif (isset($existing['macs'][$mac])) {
                    $issues[] = t('msg_import_issue_mac_exists');
                } elseif (isset($seenMacsInFile[$mac])) {
                    $issues[] = t('msg_import_issue_mac_duplicate_file');
                }
                $seenMacsInFile[$mac] = true;
            }

            if ($assetTag !== '') {
                $tKey = mb_strtolower($assetTag);
                if (isset($existing['tags'][$tKey])) {
                    $issues[] = t('msg_import_issue_tag_exists');
                } elseif (isset($seenTagsInFile[$tKey])) {
                    $issues[] = t('msg_import_issue_tag_duplicate_file');
                }
                $seenTagsInFile[$tKey] = true;
            }

            // بلا سيريال ولا ماك ولا تاغ: لا معرّف يفرّقه، فالمطابقة
            // بالنوع/الماركة/الموديل/الاسم/الموقع مع موجود أو سابق بالملف
            // تعني غالباً نفس الجهاز مكرراً
            $dedupeKey = $this->noSerialKey($type, $brand, $model, $hostName, $resolvedLocId);
            $noSerialDupSource = '';
            if ($serial === '' && $mac === '' && $assetTag === '') {
                if ($resolvedLocId > 0
                    && (isset($existing['keys'][$dedupeKey]) || isset($seenKeysInFile[$dedupeKey]))) {
                    if ($hostName !== '') {
                        // اسم جهاز مطابق = نفس الجهاز غالباً: حظر
                        $issues[] = t('msg_import_issue_no_serial_duplicate');
                        $noSerialDupSource = isset($existing['keys'][$dedupeKey]) ? 'db' : 'file';
                    } else {
                        // بلا اسم قد يكون جهازاً ثانياً من نفس الدفعة: تنبيه
                        $warnings[] = t('msg_import_warn_no_serial_duplicate_possible');
                    }
                } else {
                    $warnings[] = t('msg_import_warn_no_serial');
                }
            }
            if ($resolvedLocId > 0 && $serial === '' && $mac === '' && $assetTag === '') {
                $seenKeysInFile[$dedupeKey] = true;
            }

            $warnings = array_values(array_unique($warnings));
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
                'warnings'        => $warnings,
                'type'            => $type,
                'brand'           => $brand,
                'model'           => $model,
                'spec_name'       => $specName,
                'serial_no'       => $serial,
                'asset_tag'       => $assetTag,
                'mac_address'     => $mac,
                'host_name'       => $hostName,
                'location_id'     => $resolvedLocId,
                'location_name'   => $resolvedLocName,
                'location_from_file'    => $locFromFile,
                'location_unknown'      => $locUnknown,
                'location_input'        => $locInput,
                'location_from_default' => !$locFromFile && $resolvedLocId > 0,
                'status'          => $status,
                'status_raw'      => $statusRaw,
                'assigned_to'     => $custodyRaw,
                'assigned_to_id'  => $custodyId,
                'assigned_to_label' => $custodyLabel,
                'purchase_date'   => $pDate,
                'purchase_date_raw'   => $pRaw,
                'warranty_expiry' => $wDate,
                'warranty_expiry_raw' => $wRaw,
                'dedupe_key'      => $dedupeKey,
                'no_serial_dup_source' => $noSerialDupSource,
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
            'sheet_name'         => (string)($sheetInfo['sheet_name'] ?? ''),
            'sheets_total'       => (int)($sheetInfo['sheets_total'] ?? 1),
            'other_sheets'       => array_values((array)($sheetInfo['other_sheets'] ?? [])),
            // رمز اعتماد لمرة واحدة: إعادة إرسال نفس النموذج تُرفض
            'commit_token'       => bin2hex(random_bytes(16)),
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

        // رمز الاعتماد لمرة واحدة: نموذج أُرسل مرتين أو معاينة تبدّلت
        // بعده يُرفض بدل إدخال الصفوف مرتين. معاينة قديمة بلا رمز تمر.
        $previewToken = (string)($preview['commit_token'] ?? '');
        if ($previewToken !== ''
            && !hash_equals($previewToken, (string)($_POST['commit_token'] ?? ''))) {
            flash('import_msg', t('msg_import_commit_stale'), 'alert alert-warning');
            redirect(url('import/assets'));
            return;
        }

        // ملف معامل رُفع هنا بالغلط: لا اعتماد إلا بتأكيد صريح أنه أصول فردية
        // (قبل استهلاك الرمز/القفل حتى يقدر يؤكد ويعيد الإرسال بنفس النموذج)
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

        // قفل على مستوى قاعدة البيانات: اعتماد ثانٍ بنفس الوقت لنفس
        // المستخدم (تبويب ثانٍ/ضغطة مزدوجة) ينتظر دوره برفض واضح
        if (!$this->acquireCommitLock((int)($uid ?? 0))) {
            flash('import_msg', t('msg_import_commit_in_progress'), 'alert alert-warning');
            redirect(url('import/assets'));
            return;
        }

        // إعادة فحص وقت الاعتماد: المعاينة قد تكون قديمة، فجهاز أُدخل
        // بعدها بنفس السيريال/الماك/التاغ أو موقع حُذف لا يدخل مكرراً بصمت.
        // Asset::add يفتح معاملة لكل صف على نفس الاتصال، فلا معاملة
        // شاملة هنا؛ البديل تقرير صف-بصف: الفاشل يبقى بالمعاينة بسبب
        // واضح والرسالة تقول كم دخل وكم ما دخل، مو «نجاح» جزئي صامت.
        $existing = $this->fetchExistingAssets();
        if (empty($existing['ok'])) {
            $this->releaseCommitLock();
            flash('import_msg', t('msg_import_commit_recheck_failed'), 'alert alert-danger');
            redirect(url('import/assets'));
            return;
        }
        $users = $this->fetchUsersForCustody();
        $knownLocIds = [];
        foreach ((method_exists($this->locationModel, 'getAll')
            ? ($this->locationModel->getAll() ?: []) : []) as $l) {
            $knownLocIds[(int)($l->id ?? 0)] = true;
        }

        // استهلاك الرمز فور بدء الاعتماد الفعلي: أي إرسال مكرر بعده
        // يجد رمزاً مختلفاً فيُرفض، والصفوف الباقية تأخذ رمزاً جديداً
        if ($previewToken !== '' && isset($_SESSION['import_assets_preview'])) {
            $_SESSION['import_assets_preview']['commit_token'] = bin2hex(random_bytes(16));
        }

        $remaining = [];   // صفوف ما دخلت: تبقى بالمعاينة بأسبابها
        $failed = 0;       // كانت صالحة بالمعاينة وما دخلت وقت الاعتماد
        $skippedInvalid = 0;
        $seenSerials = [];
        $seenMacs = [];
        $seenTags = [];
        $seenKeys = [];

        foreach ($preview['rows'] as $row) {
            if (empty($row['is_valid'])) {
                $skippedInvalid++;
                $remaining[] = $row;
                continue;
            }
            if (!isset($row['warnings']) || !is_array($row['warnings'])) {
                $row['warnings'] = [];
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

            // تنظيف الوهميات أيضاً لصفوف معاينة قديمة سبقت هذا التنظيف
            $serialVal = trim((string)($row['serial_no'] ?? ''));
            if ($this->isPlaceholderValue($serialVal)) $serialVal = '';
            $tagVal = trim((string)($row['asset_tag'] ?? ''));
            if ($this->isPlaceholderValue($tagVal)) $tagVal = '';
            $hostVal = trim((string)($row['host_name'] ?? ''));
            if ($this->isPlaceholderValue($hostVal)) $hostVal = '';
            $row['serial_no'] = $serialVal;
            $row['asset_tag'] = $tagVal;
            $row['host_name'] = $hostVal;

            // الحالة والتواريخ يعاد التحقق منها وقت الاعتماد
            $statusRaw = (string)($row['status_raw'] ?? $row['status'] ?? '');
            $status = $this->canonicalStatus($statusRaw);
            if ($status === null) {
                $fail(t('msg_import_issue_status_unknown', ['status' => trim($statusRaw)]));
                continue;
            }
            $row['status'] = $status;
            $dateBad = false;
            foreach (['purchase_date', 'warranty_expiry'] as $df) {
                $rawDate = (string)($row[$df . '_raw'] ?? $row[$df] ?? '');
                $parsedDate = $this->parseImportDate($rawDate);
                if (empty($parsedDate['valid'])) {
                    $fail(t('msg_import_issue_date_invalid', [
                        'field' => t('import_field_' . $df), 'value' => trim($rawDate),
                    ]));
                    $dateBad = true;
                    break;
                }
                $row[$df] = $parsedDate['date'];
            }
            if ($dateBad) {
                continue;
            }

            // العهدة: المستخدم ما زال موجوداً، أو حلّها من النص لمعاينة قديمة
            $custodyId = isset($row['assigned_to_id']) && $row['assigned_to_id'] !== null
                ? (int)$row['assigned_to_id'] : 0;
            $custodyRaw = trim((string)($row['assigned_to'] ?? ''));
            if ($this->isPlaceholderValue($custodyRaw)) {
                $custodyRaw = '';
                $custodyId = 0;
            }
            if ($custodyId > 0) {
                if (empty($users['ok']) || !isset($users['by_id'][$custodyId])) {
                    $fail(t('msg_import_issue_custody_unknown', [
                        'value' => $custodyRaw !== '' ? $custodyRaw : (string)$custodyId,
                    ]));
                    continue;
                }
            } elseif ($custodyRaw !== '') {
                $resolvedCustody = $this->resolveCustody($custodyRaw, $users);
                if ($resolvedCustody === null) {
                    $fail(t('msg_import_issue_custody_unknown', ['value' => $custodyRaw]));
                    continue;
                }
                $custodyId = $resolvedCustody['id'];
                $row['assigned_to_id'] = $custodyId;
                $row['assigned_to_label'] = $resolvedCustody['label'];
            }

            $serialKey = mb_strtolower($serialVal);
            if ($serialKey !== '' && isset($existing['serials'][$serialKey])) {
                $fail(t('msg_import_issue_serial_exists'));
                continue;
            }
            if ($serialKey !== '' && isset($seenSerials[$serialKey])) {
                $fail(t('msg_import_issue_serial_duplicate_file'));
                continue;
            }
            $macKey = strtoupper(str_replace([' ', ':'], ['', '-'],
                trim((string)($row['mac_address'] ?? ''))));
            if ($this->isPlaceholderValue($macKey) || $this->isPlaceholderMac($macKey)) {
                $macKey = '';
                $row['mac_address'] = '';
            }
            if ($macKey !== '' && !preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $macKey)) {
                $fail(t('msg_import_issue_mac_format'));
                continue;
            }
            if ($macKey !== '' && isset($existing['macs'][$macKey])) {
                $fail(t('msg_import_issue_mac_exists'));
                continue;
            }
            if ($macKey !== '' && isset($seenMacs[$macKey])) {
                $fail(t('msg_import_issue_mac_duplicate_file'));
                continue;
            }
            $tagKey = mb_strtolower($tagVal);
            if ($tagKey !== '' && isset($existing['tags'][$tagKey])) {
                $fail(t('msg_import_issue_tag_exists'));
                continue;
            }
            if ($tagKey !== '' && isset($seenTags[$tagKey])) {
                $fail(t('msg_import_issue_tag_duplicate_file'));
                continue;
            }
            // بلا أي معرّف: مطابقة النوع/الماركة/الموديل/الاسم/الموقع
            // مع موجود بالنظام أو صف دخل بنفس الاعتماد = مكرر محتمل
            $dedupeKey = $this->noSerialKey(
                (string)($row['type'] ?? ''), (string)($row['brand'] ?? ''),
                (string)($row['model'] ?? ''), $hostVal, $locId);
            $row['dedupe_key'] = $dedupeKey;
            if ($serialKey === '' && $macKey === '' && $tagKey === '' && $hostVal !== ''
                && (isset($existing['keys'][$dedupeKey]) || isset($seenKeys[$dedupeKey]))) {
                $row['no_serial_dup_source'] = isset($existing['keys'][$dedupeKey]) ? 'db' : 'file';
                $fail(t('msg_import_issue_no_serial_duplicate'));
                continue;
            }
            if ($serialKey !== '') $seenSerials[$serialKey] = true;
            if ($macKey !== '') $seenMacs[$macKey] = true;
            if ($tagKey !== '') $seenTags[$tagKey] = true;
            if ($serialKey === '' && $macKey === '' && $tagKey === '') {
                $seenKeys[$dedupeKey] = true;
            }

            // كتالوج المواصفات: اسم نوع الجهاز بالكتالوج أولاً ثم الموديل ثم النوع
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
            $specName = trim((string)($row['spec_name'] ?? ''));
            if ($specName === '' || $this->isPlaceholderValue($specName)) {
                $specName = trim((string)($row['model'] ?? '')) !== ''
                    ? trim((string)$row['model']) : trim((string)($row['type'] ?? ''));
            }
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

            $tag = $tagVal !== '' ? $tagVal
                : 'AST-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $payload = [
                'asset_tag'       => $tag,
                'type'            => $row['type'],
                'brand'           => $row['brand'],
                'model'           => $row['model'],
                'serial_no'       => $row['serial_no'],
                'mac_address'     => $row['mac_address'],
                'host_name'       => $row['host_name'],
                'location_id'     => $locId,
                'assigned_to'     => $custodyId > 0 ? $custodyId : null,
                'status'          => $status,
                'purchase_date'   => $row['purchase_date'] ?: null,
                'warranty_expiry' => $row['warranty_expiry'] ?: null,
                'notes'           => ($row['notes'] ?? '') !== '' ? $row['notes'] : null,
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
                    if ($serialKey !== '') $existing['serials'][$serialKey] = true;
                    if ($macKey !== '') $existing['macs'][$macKey] = true;
                    $existing['tags'][mb_strtolower($tag)] = true;
                    if ($serialKey === '' && $macKey === '' && $tagKey === '') {
                        $existing['keys'][$dedupeKey] = true;
                    }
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
                'note'        => "تم استيراد ({$inserted}) جهاز دفعة واحدة من الملف: " . ($preview['file_name'] ?? '')
                    . ($failed > 0 ? " — ولم يتم إدخال {$failed} صف عند الاعتماد" : '')
                    . ($skippedInvalid > 0 ? " — وتم تخطي {$skippedInvalid} صف يحتوي على أخطاء في المعاينة" : ''),
            ]);
        }

        $this->releaseCommitLock();
        if ($remaining === []) {
            unset($_SESSION['import_assets_preview']);
            flash('import_msg', t('msg_import_done', ['count' => $inserted]), 'alert alert-success');
            redirect(url('assets/index'));
            return;
        }

        // ما دخل الكل: الصفوف الباقية تبقى بالمعاينة بأسبابها، والرسالة
        // بالأعداد كاملة بدل نجاح جزئي يبان كأنه نجاح تام، ورمز جديد
        // حتى يقدر يعيد المحاولة بعد الإصلاح
        $preview['rows'] = $remaining;
        $preview['valid_count'] = 0;
        $preview['error_count'] = count($remaining);
        $preview['commit_token'] = bin2hex(random_bytes(16));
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
                    $row['location_name'] = 'غير محدد';
                    $row['location_from_default'] = false;
                    $issues[] = t('msg_import_issue_location_missing');
                }
                $row['location_from_file'] = false;
                $row['issues'] = $issues;
                $applied++;
            }
            if (!isset($row['warnings']) || !is_array($row['warnings'])) {
                $row['warnings'] = [];
            }
            $preview['rows'][$i] = $row;
        }

        // تغيير الموقع قد يخلق/يزيل تكرار صف بلا معرّف داخل الملف نفسه:
        // نعيد حسابه بترتيب الصفوف. تكرار مصدره قاعدة البيانات يبقى كما هو.
        $dupIssue = t('msg_import_issue_no_serial_duplicate');
        $seenKeys = [];
        $valid = 0;
        foreach ($preview['rows'] as $i => $row) {
            $rowLoc = (int)($row['location_id'] ?? 0);
            $key = $this->rowNoSerialKey($row);
            $row['dedupe_key'] = $key;
            if ($this->rowHasNoIdentifier($row) && $rowLoc > 0
                && trim((string)($row['host_name'] ?? '')) !== '') {
                if (isset($seenKeys[$key])) {
                    if (($row['no_serial_dup_source'] ?? '') !== 'db') {
                        $row['no_serial_dup_source'] = 'file';
                        if (!in_array($dupIssue, (array)$row['issues'], true)) {
                            $row['issues'][] = $dupIssue;
                        }
                    }
                } elseif (($row['no_serial_dup_source'] ?? '') === 'file') {
                    $row['no_serial_dup_source'] = '';
                    $row['issues'] = array_values(array_diff((array)$row['issues'], [$dupIssue]));
                }
            } elseif (($row['no_serial_dup_source'] ?? '') === 'file') {
                // صار بلا موقع: خطأ الموقع يكفي، ويرجع الحساب عند تعيين موقع
                $row['no_serial_dup_source'] = '';
                $row['issues'] = array_values(array_diff((array)$row['issues'], [$dupIssue]));
            }
            if ($rowLoc > 0 && $this->rowHasNoIdentifier($row)) {
                $seenKeys[$key] = true;
            }
            // التنبيهات لا تمنع: الصلاحية من الأخطاء المانعة فقط
            $row['is_valid'] = empty($row['issues']);
            if ($row['is_valid']) $valid++;
            $preview['rows'][$i] = $row;
        }
        $preview['valid_count'] = $valid;
        $preview['error_count'] = count($preview['rows']) - $valid;
        $preview['default_location_id'] = $locId;
        // المعاينة تغيّرت: رمز اعتماد جديد يبطل أي نموذج اعتماد قديم مفتوح
        $preview['commit_token'] = bin2hex(random_bytes(16));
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
        return ['type','brand','model','spec_name','serial_no','asset_tag','mac_address','host_name','location','status','assigned_to','purchase_date','warranty_expiry','cpu','gpu','ram','storage','psu','os','network','notes'];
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
            ['detected' => !empty($state['lab_detected']), 'sheets' => (int)($state['lab_sheets'] ?? 1)],
            [
                'sheet_name'   => (string)($state['sheet_name'] ?? ''),
                'sheets_total' => (int)($state['sheets_total'] ?? 1),
                'other_sheets' => array_values((array)($state['other_sheets'] ?? [])),
            ]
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
            'serial_no' => ['serial','serial no','serial number','s n','sn','الرقم التسلسلي','رقم تسلسلي','سيريال','السيريال','الرقم التسلسلي للجهاز'],
            'asset_tag' => ['asset tag','tag','asset code','tag number','barcode','كود الأصل','رقم العهدة','الباركود','رقم الباركود','كود الجهاز','رمز الجهاز'],
            'spec_name' => ['device type name','spec name','type name','catalog name','specification name','اسم نوع الجهاز','نوع الجهاز بالكتالوج','نوع الجهاز في الكتالوج','اسم النوع بالكتالوج','اسم المواصفات','المواصفات','مواصفات'],
            'assigned_to' => ['assigned to','assigned','custody','custodian','assigned email','custody email','assigned to email','assigned user','email','العهدة','المستلم','بعهدة','الموظف','اسم الموظف','بريد العهدة','بريد المستلم','العهدة عند','البريد الإلكتروني','الايميل'],
            'mac_address' => ['mac','mac address','عنوان MAC','الماك','ماك','عنوان الماك','العنوان الفيزيائي','physical address'],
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

        // أعمدة تصدير فقط (معرف/أيام متبقية): تجاهل واثق لا يوقف المطابقة
        $ignoreHeaders = ['id', 'asset id', 'المعرف', 'رقم المعرف', 'days left',
            'days remaining', 'warranty days left', 'ايام متبقيه', 'الايام المتبقيه',
            'المتبقي من الضمان', 'ايام الضمان المتبقيه'];
        $guesses = [];
        foreach ($headers as $i => $h) {
            $norm = $this->normalizeHeaderText($h);
            if (in_array($this->normalizeDetectText($h), $ignoreHeaders, true)) {
                $vals = $samples[$i];
                $guesses[$i] = [
                    'field'   => '',
                    'score'   => 100,
                    'samples' => array_slice($vals, 0, 3),
                ];
                continue;
            }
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
                    if ($this->canonicalStatus($v) !== null && trim($v) !== '' && !$this->isPlaceholderValue($v)) $status++;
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
        $this->workbookSheets = [];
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
                        // بنية وصفوف كل الأوراق الظاهرة: لكشف ملفات المعامل
                        // ولمنتقي الأوراق عند تعددها
                        $activeRows = null;
                        foreach ($spreadsheet->getAllSheets() as $sh) {
                            if ($sh->getSheetState() !== \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_VISIBLE) {
                                $this->hiddenSheetsSkipped++;
                                continue;
                            }
                            $rows = $sh->toArray(null, true, true, false);
                            $this->workbookSheets[] = [
                                'name' => (string)$sh->getTitle(),
                                'rows' => is_array($rows) ? $rows : [],
                            ];
                            if ($sh === $sheet) {
                                $activeRows = $rows;
                            }
                            $head = [];
                            foreach (array_slice((array)$rows, 0, 5) as $r) {
                                if (count(array_filter((array)$r, fn($v) => trim((string)$v) !== '')) > 0) {
                                    $head = array_map(fn($v) => trim((string)$v), (array)$r);
                                    break;
                                }
                            }
                            $this->sheetMeta[] = ['name' => (string)$sh->getTitle(), 'headers' => $head];
                        }
                        return is_array($activeRows) ? $activeRows : $sheet->toArray(null, true, true, false);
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
            $this->workbookSheets = [['name' => '', 'rows' => $rows]];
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
                $this->workbookSheets[] = [
                    'name' => (string)$name,
                    'rows' => is_array($rows) ? $rows : [],
                ];
            }
            $active = (string)($wb['active'] ?? '');
            if ($active !== '' && isset($wb['sheets'][$active])) {
                return (array)$wb['sheets'][$active];
            }
            $all = array_values((array)($wb['sheets'] ?? []));
            return $all[0] ?? [];
        }
        $rows = XlsxReader::readActiveSheet($path);
        if (is_array($rows) && $rows !== []) {
            $this->workbookSheets = [['name' => '', 'rows' => $rows]];
            if ($this->sheetMeta === []) {
                $this->sheetMeta = [[
                    'name'    => '',
                    'headers' => array_map(fn($v) => trim((string)$v), (array)($rows[0] ?? [])),
                ]];
            }
        }
        return is_array($rows) ? $rows : [];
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
            'كود الأصل'       => 'asset_tag',
            'asset tag'       => 'asset_tag',
            'asset_tag'       => 'asset_tag',
            'tag'             => 'asset_tag',
            'الباركود'        => 'asset_tag',
            'رقم العهدة'      => 'asset_tag',
            'spec_name'       => 'spec_name',
            'اسم نوع الجهاز'  => 'spec_name',
            'device type name'=> 'spec_name',
            'assigned_to'     => 'assigned_to',
            'العهدة'          => 'assigned_to',
            'المستلم'         => 'assigned_to',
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

    /**
     * قيم «وهمية» ليست معرّفات حقيقية: N/A وبدون و0 ونحوها تُعامل كفارغة
     * حتى لا تتكرر كأنها سيريال/تاغ واحد لعشرات الأجهزة.
     */
    private function isPlaceholderValue(string $val): bool
    {
        $v = trim($val);
        if ($v === '') {
            return false;
        }
        $lower = mb_strtolower($v);
        $norm  = $this->normalizeDetectText($v);
        $placeholders = [
            'n/a', 'na', 'n.a.', 'n.a', 'none', 'null', 'nil', '-', '--', '---',
            '0', '00', 'unknown', 'undefined', 'tbd', 'not available',
            'not applicable', 'no serial', 'بدون', 'لا يوجد', 'لايوجد',
            'غير متوفر', 'غير متوفره', 'مو متوفر', 'غير متاح', 'غير معروف',
            'غير محدد', 'لا شيء', 'لاشيء', 'ما فيه', 'مافيه', 'بدون رقم',
            'بدون سيريال', 'لا يوجد رقم',
        ];
        return in_array($lower, $placeholders, true)
            || in_array($norm, $placeholders, true);
    }

    /** ماك وهمي: أصفار كاملة أو بثّ عام */
    private function isPlaceholderMac(string $mac): bool
    {
        $compact = strtoupper(str_replace(['-', ':', ' ', '.'], '', trim($mac)));
        return $compact === '000000000000' || $compact === 'FFFFFFFFFFFF';
    }

    /**
     * تنظيف قيمة وهمية إلى فارغة مع تنبيه غير مانع بالمعاينة.
     * يرجع القيمة بعد التنظيف.
     */
    private function clearPlaceholder(string $val, string $field, array &$warnings): string
    {
        $v = trim($val);
        if ($v !== '' && $this->isPlaceholderValue($v)) {
            $warnings[] = t('msg_import_warn_placeholder_cleared', [
                'field' => t('import_field_' . $field),
                'value' => $v,
            ]);
            return '';
        }
        return $v;
    }

    /** تطبيع نص لمفتاح تكرار: حالة أحرف وهمزات ومسافات */
    private function normalizeKeyText(string $val): string
    {
        return $this->normalizeDetectText(trim($val));
    }

    /**
     * مفتاح تكرار صف بلا سيريال ولا ماك ولا تاغ: النوع والماركة
     * والموديل واسم الجهاز والموقع. الحالة ليست جزءاً من المفتاح:
     * نفس الجهاز بحالة مختلفة ما زال مكرراً.
     */
    private function noSerialKey(string $type, string $brand, string $model, string $host, int $locId): string
    {
        return implode('|', [
            $this->normalizeKeyText($type),
            $this->normalizeKeyText($brand),
            $this->normalizeKeyText($model),
            $this->normalizeKeyText($host),
            (string)$locId,
        ]);
    }

    private function rowNoSerialKey(array $row): string
    {
        return $this->noSerialKey(
            (string)($row['type'] ?? ''),
            (string)($row['brand'] ?? ''),
            (string)($row['model'] ?? ''),
            (string)($row['host_name'] ?? ''),
            (int)($row['location_id'] ?? 0)
        );
    }

    /** هل الصف بلا أي معرّف (سيريال/ماك/تاغ) بعد تنظيف الوهميات؟ */
    private function rowHasNoIdentifier(array $row): bool
    {
        foreach (['serial_no', 'mac_address', 'asset_tag'] as $f) {
            $v = trim((string)($row[$f] ?? ''));
            if ($v !== '' && !$this->isPlaceholderValue($v)
                && !($f === 'mac_address' && $this->isPlaceholderMac($v))) {
                return false;
            }
        }
        return true;
    }

    /**
     * تحويل حالة مكتوبة (عربي/إنجليزي) للحالة الرسمية بالنظام.
     * فارغ/وهمي => Active، ومجهول => null (خطأ صف مانع).
     * انتبه: «معطل» بلا شدة = غير نشط، و«معطّل» بالشدة = تالف.
     */
    private function canonicalStatus(string $raw): ?string
    {
        $v = trim($raw);
        if ($v === '' || $this->isPlaceholderValue($v)) {
            return 'Active';
        }
        $norm = $this->normalizeDetectText($v);
        if ($norm === 'معطل' && str_contains($v, "\u{0651}")) {
            return 'Broken';
        }
        $map = [
            'Active' => ['active', 'in use', 'available', 'operational', 'working',
                'enabled', 'نشط', 'متاح', 'قيد الاستخدام', 'يعمل', 'شغال',
                'فعال', 'مستخدم', 'جاهز'],
            'Inactive' => ['inactive', 'disabled', 'not in use', 'idle', 'غير نشط',
                'معطل', 'متوقف', 'موقوف', 'غير مستخدم', 'خامل'],
            'Maintenance' => ['maintenance', 'under maintenance', 'in maintenance',
                'صيانه', 'قيد الصيانه', 'تحت الصيانه', 'بالصيانه'],
            'Repair' => ['repair', 'under repair', 'in repair', 'repairing',
                'اصلاح', 'قيد الاصلاح', 'تحت الاصلاح', 'تصليح'],
            'Broken' => ['broken', 'damaged', 'faulty', 'defective', 'not working',
                'out of order', 'تالف', 'خربان', 'عطلان', 'لا يعمل', 'ما يشتغل'],
            'Retired' => ['retired', 'decommissioned', 'out of service',
                'end of life', 'خارج الخدمه', 'متقاعد', 'خارج عن الخدمه', 'منتهي'],
            'Lost' => ['lost', 'missing', 'مفقود', 'ضائع'],
            'Disposed' => ['disposed', 'disposal', 'scrapped', 'written off',
                'مستبعد', 'تم استبعاده', 'مشطوب'],
        ];
        foreach ($map as $canonical => $synonyms) {
            foreach ($synonyms as $syn) {
                if ($norm === $this->normalizeDetectText($syn)) {
                    return $canonical;
                }
            }
        }
        return null;
    }

    /**
     * تحليل تاريخ صريح بدون غموض strtotime: ISO، ويوم/شهر/سنة
     * (ترتيب سعودي)، ورقم Excel التسلسلي، واسم شهر مكتوب.
     * @return array{date: string, valid: bool, placeholder: bool}
     *         date فارغة للفارغ/الوهمي، وvalid=false لقيمة غير مفهومة
     */
    private function parseImportDate(string $raw): array
    {
        $v = trim($raw);
        if ($v === '') {
            return ['date' => '', 'valid' => true, 'placeholder' => false];
        }
        if ($this->isPlaceholderValue($v)) {
            return ['date' => '', 'valid' => true, 'placeholder' => true];
        }
        // رقم Excel التسلسلي بدون تنسيق تاريخ
        if (is_numeric($v) && (float)$v > 20000 && (float)$v < 80000) {
            $d = $this->excelSerialToDate((float)$v);
            return ['date' => $d, 'valid' => $d !== '', 'placeholder' => false];
        }
        // إسقاط جزء الوقت إن وجد: 2026-01-15 00:00:00
        $datePart = preg_replace('/[T ]\d{1,2}:\d{2}(:\d{2})?(\.\d+)?$/', '', $v) ?? $v;
        $y = $m = $d = null;
        if (preg_match('/^(\d{4})[-\\/](\d{1,2})[-\\/](\d{1,2})$/', $datePart, $mm)) {
            [$y, $m, $d] = [(int)$mm[1], (int)$mm[2], (int)$mm[3]];
        } elseif (preg_match('/^(\d{1,2})[-\\/.](\d{1,2})[-\\/.](\d{4})$/', $datePart, $mm)) {
            // يوم أولاً دائماً: 15/01/2026 و01/15/2026 خطأ واضح لا تخمين
            [$d, $m, $y] = [(int)$mm[1], (int)$mm[2], (int)$mm[3]];
        } elseif (preg_match('/^(\d{1,2})[-\\/.](\d{1,2})[-\\/.](\d{2})$/', $datePart, $mm)) {
            [$d, $m] = [(int)$mm[1], (int)$mm[2]];
            $y = (int)$mm[3] < 70 ? 2000 + (int)$mm[3] : 1900 + (int)$mm[3];
        } elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $datePart, $mm)) {
            [$y, $m, $d] = [(int)$mm[1], (int)$mm[2], (int)$mm[3]];
        } elseif (preg_match('/[A-Za-z]{3,}/', $datePart)) {
            // اسم شهر مكتوب (15 Jan 2026): لا غموض فيه
            $ts = strtotime($datePart);
            if ($ts !== false) {
                return ['date' => date('Y-m-d', $ts), 'valid' => true, 'placeholder' => false];
            }
            return ['date' => '', 'valid' => false, 'placeholder' => false];
        } else {
            return ['date' => '', 'valid' => false, 'placeholder' => false];
        }
        if ($y < 1970 || $y > 2100 || !checkdate($m, $d, $y)) {
            return ['date' => '', 'valid' => false, 'placeholder' => false];
        }
        return [
            'date' => sprintf('%04d-%02d-%02d', $y, $m, $d),
            'valid' => true,
            'placeholder' => false,
        ];
    }

    /**
     * الأجهزة الموجودة لمقارنات التكرار: سيريال/ماك/تاغ (بدون الوهميات
     * المسجلة قديماً) ومفاتيح الصفوف بلا معرّف.
     * @return array{ok: bool, serials: array, macs: array, tags: array, keys: array}
     */
    private function fetchExistingAssets(): array
    {
        $out = ['ok' => false, 'serials' => [], 'macs' => [], 'tags' => [], 'keys' => []];
        try {
            $this->db->query("SELECT type, brand, model, host_name, location_id,
                serial_no, mac_address, asset_tag FROM assets");
            foreach ($this->db->resultSet() ?: [] as $ex) {
                $sv = trim((string)($ex->serial_no ?? ''));
                if ($sv !== '' && !$this->isPlaceholderValue($sv)) {
                    $out['serials'][mb_strtolower($sv)] = true;
                }
                $mv = strtoupper(str_replace([' ', ':'], ['', '-'],
                    trim((string)($ex->mac_address ?? ''))));
                if ($mv !== '' && !$this->isPlaceholderValue($mv)
                    && !$this->isPlaceholderMac($mv)) {
                    $out['macs'][$mv] = true;
                }
                $tv = trim((string)($ex->asset_tag ?? ''));
                if ($tv !== '' && !$this->isPlaceholderValue($tv)) {
                    $out['tags'][mb_strtolower($tv)] = true;
                }
                // مفتاح التكرار لكل الأصول: الصف بلا معرّف يأخذ كوداً
                // مولداً عند حفظه، فلو قصرنا المفتاح على أصول بلا معرّف
                // لما انكشف تكراره عند إعادة رفع نفس الملف. قوة المطابقة
                // (حظر/تنبيه) تُحسم عند المقارنة حسب وجود اسم الجهاز.
                $host = trim((string)($ex->host_name ?? ''));
                if ($this->isPlaceholderValue($host)) {
                    $host = '';
                }
                $out['keys'][$this->noSerialKey(
                    (string)($ex->type ?? ''), (string)($ex->brand ?? ''),
                    (string)($ex->model ?? ''), $host,
                    (int)($ex->location_id ?? 0))] = true;
            }
            $out['ok'] = true;
        } catch (Throwable $e) {
            // ok=false: المعاينة تتجاهل، والاعتماد يرفض بدل إدخال مكرر
        }
        return $out;
    }

    /**
     * مستخدمون لحلّ العهدة: بالبريد أو الاسم الفريد أو الرقم.
     * @return array{ok: bool, by_email: array, by_name: array, by_id: array}
     */
    private function fetchUsersForCustody(): array
    {
        $out = ['ok' => false, 'by_email' => [], 'by_name' => [], 'by_id' => []];
        try {
            $this->db->query("SELECT id, name, email FROM users");
            foreach ($this->db->resultSet() ?: [] as $u) {
                $id = (int)($u->id ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $name  = trim((string)($u->name ?? ''));
                $email = trim((string)($u->email ?? ''));
                $out['by_id'][$id] = ['name' => $name, 'email' => $email];
                if ($email !== '') {
                    $out['by_email'][mb_strtolower($email)] = $id;
                }
                if ($name !== '') {
                    $out['by_name'][$this->normalizeKeyText($name)][] = $id;
                }
            }
            $out['ok'] = true;
        } catch (Throwable $e) {
            // ok=false وأي قيمة عهدة بالملف تصير خطأ صف واضح
        }
        return $out;
    }

    /**
     * حلّ قيمة عهدة واحدة: بريد مطابق تماماً (بدون حساسية حالة)،
     * أو اسم فريد، أو رقم مستخدم. مجهول/ملتبس => null.
     * @return array{id: int, label: string}|null
     */
    private function resolveCustody(string $raw, array $users): ?array
    {
        $v = trim($raw);
        if ($v === '' || empty($users['ok'])) {
            return null;
        }
        $id = 0;
        if (ctype_digit($v)) {
            $id = isset($users['by_id'][(int)$v]) ? (int)$v : 0;
        } elseif (isset($users['by_email'][mb_strtolower($v)])) {
            $id = (int)$users['by_email'][mb_strtolower($v)];
        } else {
            $ids = $users['by_name'][$this->normalizeKeyText($v)] ?? [];
            $id = count($ids) === 1 ? (int)$ids[0] : 0;
        }
        if ($id <= 0 || !isset($users['by_id'][$id])) {
            return null;
        }
        $info = $users['by_id'][$id];
        $label = $info['name'] !== '' ? $info['name'] : $info['email'];
        if ($info['name'] !== '' && $info['email'] !== '') {
            $label .= ' (' . $info['email'] . ')';
        }
        return ['id' => $id, 'label' => $label];
    }

    /** قفل اعتماد على مستوى قاعدة البيانات لكل مستخدم (GET_LOCK بدون انتظار) */
    private function acquireCommitLock(int $uid): bool
    {
        $this->commitLockName = 'rafd_import_commit_' . max(0, $uid);
        try {
            $this->db->query("SELECT GET_LOCK(:lock_name, 0) AS got");
            $this->db->bind(':lock_name', $this->commitLockName);
            $row = $this->db->single();
            if ((int)($row->got ?? 0) !== 1) {
                return false;
            }
            $this->commitLockHeld = true;
            // redirect() ينهي التنفيذ بـexit: التحرير عند الإغلاق يغطي كل المسارات
            register_shutdown_function(function (): void {
                $this->releaseCommitLock();
            });
            return true;
        } catch (Throwable $e) {
            // تعذّر القفل نفسه (لا انشغاله): نكمل بحماية رمز الاعتماد بالجلسة،
            // وفحص قاعدة البيانات بعدها سيفشل أصلاً إن كانت القاعدة واقفة
            error_log('[ImportController::commit] GET_LOCK failed: ' . $e->getMessage());
            return true;
        }
    }

    private function releaseCommitLock(): void
    {
        if (!$this->commitLockHeld || $this->commitLockName === null) {
            return;
        }
        $this->commitLockHeld = false;
        try {
            $this->db->query("SELECT RELEASE_LOCK(:lock_name) AS released");
            $this->db->bind(':lock_name', $this->commitLockName);
            $this->db->single();
        } catch (Throwable $e) {
            // الاتصال يُغلق بنهاية الطلب فيتحرر القفل تلقائياً
        }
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
        // لا إفراغ صامت: الفارغ/الوهمي يرجع فارغاً، والصحيح بصيغة ISO،
        // وغير المفهوم يرجع كما هو ليُعلَّم خطأً عند المستدعي
        $parsed = $this->parseImportDate($val);
        if ($parsed['valid']) {
            return $parsed['date'];
        }
        return trim($val);
    }
}