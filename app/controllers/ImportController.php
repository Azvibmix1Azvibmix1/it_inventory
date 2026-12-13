<?php

if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}

class ImportController extends Controller
{
    private $db;
    private $assetModel;
    private $locationModel;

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

        $this->view('import/assets', [
            'locations' => $locations,
            'preview'   => $preview,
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
            flash('import_msg', t('msg_import_empty_file'), 'alert alert-warning');
            redirect('index.php?page=import/assets');
            return;
        }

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

        // تطبيع أسماء الأعمدة في الصف الأول
        $headers = array_map(fn($h) => $this->normalizeHeader((string)$h), $rawRows[0]);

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

        redirect('index.php?page=import/assets');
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
        unset($_SESSION['import_assets_preview']);
        redirect('index.php?page=import/assets');
    }

    private function parseSpreadsheetFile(string $path, string $ext): array
    {
        // استخدام PhpSpreadsheet إن وجدت لملفات xlsx / xls
        $autoload = APPROOT . '/../vendor/autoload.php';
        if (in_array($ext, ['xlsx', 'xls'], true) && is_file($autoload)) {
            require_once $autoload;
            if (class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
                try {
                    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
                    $sheet       = $spreadsheet->getActiveSheet();
                    return $sheet->toArray(null, true, true, false);
                } catch (Throwable $e) {
                    return [];
                }
            }
        }

        // قراءة CSV (مع اكتشاف الفاصلة , أو ;)
        $rows = [];
        if (($handle = fopen($path, 'r')) !== false) {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                fclose($handle);
                return [];
            }
            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
            $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';
            rewind($handle);

            while (($data = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                if (!empty($data[0])) {
                    $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$data[0]);
                }
                $rows[] = $data;
            }
            fclose($handle);
        }
        return $rows;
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
            'ملاحظات'         => 'notes',
        ];
        return $map[$h] ?? '';
    }

    private function normalizeDate(string $val): string
    {
        $val = trim($val);
        if ($val === '') return '';
        $ts = strtotime($val);
        return $ts ? date('Y-m-d', $ts) : '';
    }
}