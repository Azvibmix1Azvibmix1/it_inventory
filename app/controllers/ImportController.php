<?php

if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}

class ImportController extends Controller
{
    private $db;
    private $assetModel;
    private $locationModel;
    private $parseError = '';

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
        if (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="assets_import_template.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM لدعم العربي في Excel

        fputcsv($out, [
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
            'notes',
        ], ',', '"', '');

        // صفين تجريبيين لتوضيح طريقة التعبئة
        fputcsv($out, [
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
            'دفعة المعامل الجديدة',
        ], ',', '"', '');

        fputcsv($out, [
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
            '',
        ], ',', '"', '');

        fclose($out);
        exit;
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
            redirect('index.php?page=import/assets');
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=import/assets');
        }

        if (empty($_FILES['import_file']['tmp_name']) || !is_uploaded_file($_FILES['import_file']['tmp_name'])) {
            flash('import_msg', t('msg_import_choose_file'), 'alert alert-danger');
            redirect('index.php?page=import/assets');
            return;
        }

        $fileName   = (string)($_FILES['import_file']['name'] ?? '');
        $tmpPath    = (string)$_FILES['import_file']['tmp_name'];
        $ext        = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $defaultLoc = (int)($_POST['default_location_id'] ?? 0);

        if (!in_array($ext, ['csv', 'xlsx', 'xls'], true)) {
            flash('import_msg', t('msg_import_unsupported_format'), 'alert alert-danger');
            redirect('index.php?page=import/assets');
            return;
        }

        $rawRows = $this->parseSpreadsheetFile($tmpPath, $ext);
        if (count($rawRows) < 2) {
            $msgKey = 'msg_import_empty_file';
            if ($this->parseError === 'xls_needs_vendor') {
                $msgKey = 'msg_import_xls_needs_vendor';
            } elseif ($this->parseError === 'unreadable') {
                $msgKey = 'msg_import_unreadable_file';
            }
            flash('import_msg', t($msgKey), 'alert alert-warning');
            redirect('index.php?page=import/assets');
            return;
        }

        // حماية من المحتوى الثنائي (ملف تالف أو صيغة مقنّعة) قبل خطوة المطابقة
        if ($this->looksBinary((array)$rawRows[0])) {
            flash('import_msg', t('msg_import_unreadable_file'), 'alert alert-danger');
            redirect('index.php?page=import/assets');
            return;
        }

        // حدود أمان لحفظ الصفوف الخام في الجلسة أثناء خطوة المطابقة
        if (count($rawRows) > 2001 || count((array)$rawRows[0]) > 30) {
            flash('import_msg', t('msg_import_too_large'), 'alert alert-danger');
            redirect('index.php?page=import/assets');
            return;
        }
        $rawRows = array_map(fn($r) => array_map(
            fn($v) => mb_substr(trim((string)$v), 0, 500),
            array_values((array)$r)
        ), $rawRows);

        $headersRaw = array_map(fn($h) => trim((string)$h), (array)$rawRows[0]);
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
                $this->buildPreview($rawRows, $saved, $fileName, $defaultLoc);
                redirect('index.php?page=import/assets');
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
            $this->buildPreview($rawRows, $mapping, $fileName, $defaultLoc);
            redirect('index.php?page=import/assets');
            return;
        }

        unset($_SESSION['import_assets_preview']);
        $_SESSION['import_assets_mapping'] = [
            'file_name'          => $fileName,
            'default_location_id'=> $defaultLoc,
            'headers'            => $headersRaw,
            'guesses'            => $guesses,
            'signature'          => $signature,
            'rows'               => $rawRows,
        ];
        redirect('index.php?page=import/assets');
    }

    private function buildPreview(array $rawRows, array $mapping, string $fileName, int $defaultLoc): void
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
        foreach ($locationsAll as $l) {
            $lid = (int)$l->id;
            $ar  = mb_strtolower(trim((string)($l->name_ar ?? '')));
            $en  = mb_strtolower(trim((string)($l->name_en ?? ($l->name ?? ''))));
            $locById[$lid] = (string)($l->name_ar ?? $l->name_en ?? "موقع #{$lid}");
            if ($ar !== '') $locByName[$ar] = $lid;
            if ($en !== '') $locByName[$en] = $lid;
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

            $mac = strtoupper(str_replace([' ', ':'], ['', '-'], $rawMac));

            // تحديد الموقع
            $resolvedLocId = 0;
            if ($locInput !== '') {
                if (ctype_digit($locInput) && isset($locById[(int)$locInput])) {
                    $resolvedLocId = (int)$locInput;
                } else {
                    $resolvedLocId = $locByName[mb_strtolower($locInput)] ?? 0;
                }
            }
            if ($resolvedLocId <= 0 && $defaultLoc > 0) {
                $resolvedLocId = $defaultLoc;
            }
            $resolvedLocName = $resolvedLocId > 0 ? ($locById[$resolvedLocId] ?? "موقع #{$resolvedLocId}") : 'غير محدد';

            // فحص صحة الصف والتكرار ونطاق المواقع
            $issues = [];
            if ($type === '') {
                $issues[] = t('msg_import_issue_type_required');
            }
            if ($resolvedLocId <= 0) {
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
                'status'          => $status,
                'purchase_date'   => $pDate,
                'warranty_expiry' => $wDate,
                'notes'           => $notes,
            ];
        }

        $_SESSION['import_assets_preview'] = [
            'file_name'   => $fileName,
            'valid_count' => $validCount,
            'error_count' => $errorCount,
            'rows'        => $parsedRows,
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
            redirect('index.php?page=import/assets');
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=import/assets');
        }

        $preview = $_SESSION['import_assets_preview'] ?? null;
        if (!$preview || empty($preview['rows'])) {
            flash('import_msg', t('msg_import_no_preview'), 'alert alert-warning');
            redirect('index.php?page=import/assets');
            return;
        }

        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        $cleanAllowedLocs = is_array($allowedLocs)
            ? array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)))
            : null;

        $uid      = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        $inserted = 0;

        foreach ($preview['rows'] as $row) {
            if (empty($row['is_valid'])) {
                continue;
            }

            $locId = (int)$row['location_id'];
            if (is_array($cleanAllowedLocs) && !in_array($locId, $cleanAllowedLocs, true)) {
                continue;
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

            try {
                if ($this->assetModel->add($payload)) {
                    $inserted++;
                }
            } catch (Throwable $e) {
                // تخطي أي صف تعذر إدخاله والاستمرار
            }
        }

        unset($_SESSION['import_assets_preview']);

        if ($inserted > 0 && class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'assets',
                'action_type' => 'create',
                'item_id'     => 0,
                'item_name'   => 'استيراد جماعي من Excel',
                'note'        => "تم استيراد ({$inserted}) جهاز دفعة واحدة من الملف: " . ($preview['file_name'] ?? ''),
            ]);
        }

        flash('import_msg', t('msg_import_done', ['count' => $inserted]), 'alert alert-success');
        redirect('index.php?page=assets/index');
    }

    public function clear()
    {
        unset($_SESSION['import_assets_preview'], $_SESSION['import_assets_mapping']);
        redirect('index.php?page=import/assets');
    }

    public static function importFields(): array
    {
        return ['type','brand','model','serial_no','mac_address','host_name','location','status','purchase_date','warranty_expiry','notes'];
    }

    /** اعتماد مطابقة الأعمدة المختارة يدوياً ثم بناء المعاينة */
    public function mapping()
    {
        if (function_exists('requireCan')) {
            requireCan('import.create', 'import/assets');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=import/assets');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=import/assets');
        }
        $state = $_SESSION['import_assets_mapping'] ?? null;
        if (!$state || empty($state['rows']) || empty($state['headers'])) {
            flash('import_msg', t('msg_import_no_mapping'), 'alert alert-warning');
            redirect('index.php?page=import/assets');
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
            redirect('index.php?page=import/assets');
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
            (int)($state['default_location_id'] ?? 0)
        );
        redirect('index.php?page=import/assets');
    }

    public function deleteMappingTemplate()
    {
        if (function_exists('requireCan')) {
            requireCan('import.create', 'import/assets');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=import/assets');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=import/assets');
        }
        $sig = (string)($_POST['signature'] ?? '');
        $templates = $this->mappingTemplates();
        if ($sig !== '' && isset($templates[$sig])) {
            unset($templates[$sig]);
            $this->saveMappingTemplates($templates);
            flash('import_msg', t('msg_import_template_deleted'), 'alert alert-success');
        }
        redirect('index.php?page=import/assets');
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
                        } elseif (mb_strlen($nw) >= 3 && mb_strpos($norm, $nw) !== false) {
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

        if (in_array($ext, ['xlsx', 'xls'], true)) {
            // استخدام PhpSpreadsheet إن وجدت لملفات xlsx / xls
            $autoload = APPROOT . '/../vendor/autoload.php';
            if (is_file($autoload)) {
                require_once $autoload;
                if (class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
                    try {
                        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
                        $sheet       = $spreadsheet->getActiveSheet();
                        return $sheet->toArray(null, true, true, false);
                    } catch (Throwable $e) {
                        $this->parseError = 'unreadable';
                        return [];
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
            if ($rows === []) {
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

    /**
     * قارئ XLSX أصلي بدون مكتبات: ZipArchive + SimpleXML.
     * يقرأ الورقة النشطة (أو الأولى)، النصوص المشتركة والمضمنة،
     * القيم المخزنة للصيغ، ويحوّل التواريخ من الرقم التسلسلي.
     */
    private function parseXlsxNative(string $path): array
    {
        if (!class_exists('ZipArchive') || !class_exists('SimpleXMLElement')) {
            return [];
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return [];
        }

        try {
            $workbook = $this->xlsxXml($zip, 'xl/workbook.xml');
            if ($workbook === null) {
                return [];
            }

            // نظام تاريخ 1904؟
            $date1904 = false;
            foreach ($this->xlsxQuery($workbook, '//m:workbookPr') as $pr) {
                $v = strtolower((string)($pr['date1904'] ?? ''));
                $date1904 = in_array($v, ['1', 'true'], true);
            }

            // تحديد الورقة النشطة ثم مسارها من العلاقات
            $activeTab = 0;
            foreach ($this->xlsxQuery($workbook, '//m:workbookView') as $view) {
                $activeTab = max(0, (int)($view['activeTab'] ?? 0));
                break;
            }
            $sheets = $this->xlsxQuery($workbook, '//m:sheets/m:sheet');
            if ($sheets === []) {
                return [];
            }
            $sheetEl = $sheets[min($activeTab, count($sheets) - 1)];

            $sheetPath = null;
            // مساحة اسم العلاقات قد تُعلن على الجذر أو على عنصر الورقة نفسه
            $rid = '';
            $relNsCandidates = array_unique(array_filter([
                $workbook->getNamespaces(true)['r'] ?? null,
                $sheetEl->getNamespaces(true)['r'] ?? null,
                'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
            ]));
            foreach ($relNsCandidates as $relNs) {
                $rid = (string)($sheetEl->attributes($relNs)['id'] ?? '');
                if ($rid !== '') break;
            }
            $rels = $this->xlsxXml($zip, 'xl/_rels/workbook.xml.rels');
            if ($rels !== null && $rid !== '') {
                foreach ($this->xlsxQuery($rels, '//m:Relationship') as $rel) {
                    if ((string)($rel['Id'] ?? '') === $rid) {
                        $target = ltrim((string)($rel['Target'] ?? ''), '/');
                        $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                        break;
                    }
                }
            }
            if ($sheetPath === null || $zip->locateName($sheetPath) === false) {
                $sheetPath = 'xl/worksheets/sheet1.xml';
            }
            $sheet = $this->xlsxXml($zip, $sheetPath);
            if ($sheet === null) {
                return [];
            }

            // النصوص المشتركة
            $shared = [];
            $sharedXml = $this->xlsxXml($zip, 'xl/sharedStrings.xml');
            if ($sharedXml !== null) {
                foreach ($this->xlsxQuery($sharedXml, '//m:si') as $si) {
                    $shared[] = $this->xlsxText($si);
                    if (count($shared) >= 100000) break;
                }
            }

            // أنماط التواريخ من styles.xml
            $dateStyles = $this->xlsxDateStyles($zip);

            $rows = [];
            foreach ($this->xlsxQuery($sheet, '//m:sheetData/m:row') as $rowEl) {
                $rowNum = (int)($rowEl['r'] ?? (count($rows) + 1));
                if ($rowNum < 1 || $rowNum > 2100) {
                    if ($rowNum > 2100) break;
                    continue;
                }
                $cells = [];
                foreach ($this->xlsxQuery($rowEl, 'm:c') as $c) {
                    $col = $this->xlsxColIndex((string)($c['r'] ?? ''));
                    if ($col < 0 || $col > 40) continue;
                    $cells[$col] = $this->xlsxCellValue($c, $shared, $dateStyles, $date1904);
                }
                if ($cells === []) {
                    $rows[$rowNum] = [];
                    continue;
                }
                $line = array_fill(0, max(array_keys($cells)) + 1, '');
                foreach ($cells as $i => $v) {
                    $line[$i] = $v;
                }
                $rows[$rowNum] = $line;
            }
        } catch (Throwable $e) {
            return [];
        } finally {
            $zip->close();
        }

        if ($rows === []) {
            return [];
        }
        ksort($rows);
        $rows = array_values($rows);
        // حذف الصفوف الفارغة من البداية والنهاية
        while ($rows !== [] && count(array_filter($rows[0], fn($v) => trim((string)$v) !== '')) === 0) {
            array_shift($rows);
        }
        while ($rows !== [] && count(array_filter(end($rows), fn($v) => trim((string)$v) !== '')) === 0) {
            array_pop($rows);
        }
        return $rows;
    }

    /** قراءة XML من داخل ملف XLSX مع حد حجم وحماية من الكيانات الخارجية */
    private function xlsxXml(ZipArchive $zip, string $name): ?SimpleXMLElement
    {
        $idx = $zip->locateName($name);
        if ($idx === false) {
            return null;
        }
        $stat = $zip->statIndex($idx);
        if ($stat === false || (int)($stat['size'] ?? 0) > 20 * 1024 * 1024) {
            return null;
        }
        $xml = $zip->getFromIndex($idx);
        if ($xml === false || trim($xml) === '') {
            return null;
        }
        $prev = libxml_use_internal_errors(true);
        $el = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        return $el === false ? null : $el;
    }

    /** XPath بمساحة الاسم الرئيسية للملف إن وجدت */
    private function xlsxQuery(SimpleXMLElement $el, string $expr): array
    {
        $ns = $el->getNamespaces(true);
        $main = $ns[''] ?? null;
        if ($main) {
            $el->registerXPathNamespace('m', $main);
        } else {
            $expr = str_replace('m:', '', $expr);
        }
        $res = $el->xpath($expr);
        return $res === false ? [] : $res;
    }

    /** جمع نصوص t داخل عنصر (نص مشترك/مضمن) مع تجاهل النطق الصوتي rPh */
    private function xlsxText(SimpleXMLElement $el): string
    {
        $out = '';
        $mainNs = $el->getNamespaces(true)[''] ?? null;
        $children = $mainNs ? $el->children($mainNs) : $el->children();
        foreach ($children as $child) {
            $name = $child->getName();
            if ($name === 'rPh') {
                continue;
            }
            if ($name === 't') {
                $out .= (string)$child;
            } else {
                $out .= $this->xlsxText($child);
            }
        }
        return $out;
    }

    /** مؤشر عمود صفري من مرجع خلية مثل BC12 */
    private function xlsxColIndex(string $ref): int
    {
        if (!preg_match('/^([A-Z]+)/i', $ref, $m)) {
            return -1;
        }
        $col = 0;
        foreach (str_split(strtoupper($m[1])) as $ch) {
            $col = $col * 26 + (ord($ch) - 64);
        }
        return $col - 1;
    }

    /** فهارس أنماط الخلايا التي تمثل تاريخاً */
    private function xlsxDateStyles(ZipArchive $zip): array
    {
        $styles = $this->xlsxXml($zip, 'xl/styles.xml');
        if ($styles === null) {
            return [];
        }
        $custom = [];
        foreach ($this->xlsxQuery($styles, '//m:numFmts/m:numFmt') as $fmt) {
            $custom[(int)($fmt['numFmtId'] ?? 0)] = (string)($fmt['formatCode'] ?? '');
        }
        $builtinDate = [14,15,16,17,18,19,20,21,22,27,28,29,30,31,32,33,34,35,36,45,46,47,50,57];
        $dateStyles = [];
        $xfs = $this->xlsxQuery($styles, '//m:cellXfs/m:xf');
        foreach ($xfs as $i => $xf) {
            $id = (int)($xf['numFmtId'] ?? 0);
            if (in_array($id, $builtinDate, true)) {
                $dateStyles[$i] = true;
                continue;
            }
            if (isset($custom[$id])) {
                // إزالة النصوص المقتبسة والأقسام الملونة قبل الفحص
                $code = preg_replace('/"[^"]*"/', '', $custom[$id]);
                $code = preg_replace('/\[[^\]]*\]/', '', (string)$code);
                if (preg_match('/(yyyy|yy|dd|hh|ss|m{1,4}[\/\-.]|[\/\-.]m{1,4}|d{1,2}[\/\-.])/i', (string)$code)) {
                    $dateStyles[$i] = true;
                }
            }
        }
        return $dateStyles;
    }

    private function xlsxCellValue(SimpleXMLElement $c, array $shared, array $dateStyles, bool $date1904): string
    {
        $type = (string)($c['t'] ?? 'n');

        if ($type === 'inlineStr') {
            foreach ($this->xlsxQuery($c, 'm:is') as $is) {
                return $this->xlsxText($is);
            }
            return '';
        }

        $v = null;
        foreach ($this->xlsxQuery($c, 'm:v') as $vEl) {
            $v = (string)$vEl;
            break;
        }
        if ($v === null) {
            return ''; // صيغة بدون قيمة مخزنة أو خلية فارغة
        }

        switch ($type) {
            case 's':
                return $shared[(int)$v] ?? '';
            case 'str':
                return $v;
            case 'b':
                return ($v === '1' || strtolower($v) === 'true') ? 'TRUE' : 'FALSE';
            case 'e':
                return '';
            case 'd':
                return substr($v, 0, 10);
            default:
                $styleIdx = isset($c['s']) ? (int)$c['s'] : -1;
                if ($styleIdx >= 0 && isset($dateStyles[$styleIdx]) && is_numeric($v)) {
                    return $this->excelSerialToDate((float)$v, $date1904);
                }
                // أعداد صحيحة مخزنة كعشرية: 123.0 تصبح 123
                if (preg_match('/^-?\d+\.0+$/', $v)) {
                    return substr($v, 0, strpos($v, '.'));
                }
                return $v;
        }
    }

    /** تحويل الرقم التسلسلي لتاريخ Excel إلى Y-m-d */
    private function excelSerialToDate(float $serial, bool $date1904 = false): string
    {
        if ($serial <= 0) {
            return '';
        }
        $base = $date1904 ? '1904-01-01' : '1899-12-30';
        $days = (int)floor($serial);
        $ts = strtotime($base . ' +' . $days . ' days');
        return $ts ? date('Y-m-d', $ts) : '';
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
        ];
        return $map[$h] ?? '';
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