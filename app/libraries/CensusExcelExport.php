<?php

/**
 * تصدير Excel بنفس تنسيق ملف حصر الأجهزة الأصلي:
 * ورقة RTL لكل مقر، وكل صف مجموعة أجهزة داخل معمل، والأعمدة
 * بنفس ترتيب الملف الأصلي (من اليمين لليسار عند العرض RTL):
 * ح | معمل | نوع الجهاز | المعالج | كرت الشاشة | الرام | الذاكرة |
 * مزود الطاقة | النظام | الانترنت | العدد الاجهزة | نوع الشاشة |
 * العدد الشاشات | التطوير | الويندوز | البرامج والتحديثات
 *
 * بهذا الشكل يمكن إعادة استيراد الملف المُصدَّر من صفحة المعامل
 * مباشرة (المستورِد يعرف هذه العناوين).
 */
class CensusExcelExport
{
    /** عروض الأعمدة مقاربة لورقة «المقر الرئيسي-طالبات» بالملف الأصلي */
    public const WIDTHS = [
        7.375, 22.625, 25.75, 18.75, 22.75, 9.75, 11.75, 12.625,
        20.125, 12.125, 13.75, 19.125, 13.875, 12.875, 16.0, 24.0,
    ];

    /** عناوين الأعمدة بترتيب الملف الأصلي (تُترجم حسب لغة الواجهة) */
    public static function headers(): array
    {
        $keys = [
            'census_seq', 'census_lab', 'census_device_type', 'census_cpu',
            'census_gpu', 'census_ram', 'census_storage', 'census_psu',
            'census_os', 'census_network', 'census_device_count',
            'census_monitor_type', 'census_monitor_count', 'census_upgrade',
            'census_windows', 'census_software',
        ];
        if (function_exists('t')) {
            return array_map(fn($k) => t($k), $keys);
        }
        return ['ح', 'معمل', 'نوع الجهاز', 'المعالج', 'كرت الشاشة', 'الرام',
                'الذاكرة', 'مزود الطاقة', 'النظام', 'الانترنت', 'العدد الاجهزة',
                'نوع الشاشة', 'العدد الشاشات', 'التطوير', 'الويندوز',
                'البرامج والتحديثات'];
    }

    /**
     * صف حصر واحد من مجموعة أجهزة (كائن أو مصفوفة بحقول المجموعة).
     * قيم المجموعة أولاً، ومواصفات نوع الجهاز المرتبط احتياطاً عند
     * فراغ قيمة بالمجموعة ($spec بحقول name/cpu/gpu/...).
     */
    public static function row(int $seq, string $labName, $group, $spec = null): array
    {
        $g = is_object($group) ? get_object_vars($group) : (array)$group;
        $s = is_object($spec) ? get_object_vars($spec) : (array)($spec ?? []);
        $pick = function (string $groupField, string $specField = '') use ($g, $s): string {
            $v = trim((string)($g[$groupField] ?? ''));
            if ($v === '' && $specField !== '') {
                $v = trim((string)($s[$specField] ?? ''));
            }
            return $v;
        };
        $count = function (string $field) use ($g) {
            $v = $g[$field] ?? '';
            return ($v === '' || $v === null) ? '' : (int)$v;
        };
        return [
            $seq,
            $labName,
            $pick('device_type', 'name'),
            $pick('cpu', 'cpu'),
            $pick('gpu', 'gpu'),
            $pick('ram', 'ram'),
            $pick('storage', 'storage'),
            $pick('psu', 'psu'),
            $pick('os', 'os'),
            $pick('network', 'network'),
            $count('device_count'),
            $pick('monitor_type'),
            $count('monitor_count'),
            $pick('upgrade_status'),
            $pick('windows'),
            $pick('software'),
        ];
    }

    /**
     * يبني أوراق الحصر من صفوف مجموعات جاهزة:
     * كل عنصر ['campus'=>..., 'lab'=>..., 'group'=>..., 'spec'=>...]
     * ورقة لكل مقر (بترتيب أول ظهور)، والمقر الفارغ يذهب لورقة
     * «بدون مقر» أخيرة، والترقيم «ح» يبدأ من 1 بكل ورقة.
     * $extraNoCampusRows صفوف حصر جاهزة (بدون ترقيم) تُلحق بورقة
     * «بدون مقر» (مثل أنواع أجهزة غير مستخدمة بأي معمل).
     *
     * @return array<int,array{name:string,rows:array,widths:array}>
     */
    public static function sheets(array $items, array $extraNoCampusRows = [], string $noCampusName = 'بدون مقر'): array
    {
        $byCampus = [];
        $noCampus = [];
        foreach ($items as $item) {
            $campus = trim((string)($item['campus'] ?? ''));
            if ($campus === '') {
                $noCampus[] = $item;
            } else {
                $byCampus[$campus][] = $item;
            }
        }

        $sheets = [];
        foreach ($byCampus as $campus => $campusItems) {
            $rows = [self::headers()];
            foreach (array_values($campusItems) as $i => $item) {
                $rows[] = self::row(
                    $i + 1,
                    (string)($item['lab'] ?? ''),
                    $item['group'] ?? [],
                    $item['spec'] ?? null
                );
            }
            $sheets[] = ['name' => $campus, 'rows' => $rows, 'widths' => self::WIDTHS];
        }

        if ($noCampus !== [] || $extraNoCampusRows !== []) {
            $rows = [self::headers()];
            $seq = 0;
            // الأنواع غير المستخدمة (معمل فارغ) أولاً قبل أي معمل حقيقي:
            // لو جاءت بعده، مستورِد يعتمد خلايا مدمجة (اسم المعمل يظهر
            // بأول صف فقط) سيلحقها بآخر معمل بالغلط. والمستورِد عندنا
            // يميزها أيضاً بعدّاد فارغ، فهذا دفاع مزدوج.
            foreach ($extraNoCampusRows as $row) {
                $row = array_values((array)$row);
                $row[0] = ++$seq;
                $rows[] = $row;
            }
            foreach ($noCampus as $item) {
                $rows[] = self::row(
                    ++$seq,
                    (string)($item['lab'] ?? ''),
                    $item['group'] ?? [],
                    $item['spec'] ?? null
                );
            }
            $sheets[] = ['name' => $noCampusName, 'rows' => $rows, 'widths' => self::WIDTHS];
        }

        if ($sheets === []) {
            $sheets[] = [
                'name'   => $noCampusName,
                'rows'   => [self::headers()],
                'widths' => self::WIDTHS,
            ];
        }
        return $sheets;
    }

    /**
     * يبني xlsx متعدد الأوراق باتجاه RTL دائماً (مثل ملف الحصر):
     * PhpSpreadsheet إن وُجدت vendor، وإلا الكاتب الأصلي XlsxWriter،
     * ويعيد null إن تعذّر الاثنان (لا zip) فيسقط المستدعي إلى CSV.
     *
     * @param array<int,array{name:string,rows:array,widths?:array,filter?:bool,header_row?:int}> $sheets
     */
    public static function buildXlsx(array $sheets): ?string
    {
        $xlsx = self::buildWithSpreadsheet($sheets);
        if ($xlsx !== null) {
            return $xlsx;
        }
        try {
            if (!class_exists('XlsxWriter') && defined('APPROOT')
                && is_file(APPROOT . '/libraries/XlsxWriter.php')) {
                require_once APPROOT . '/libraries/XlsxWriter.php';
            }
            if (!class_exists('XlsxWriter')) {
                return null;
            }
            return XlsxWriter::buildSheets($sheets, true);
        } catch (Throwable $e) {
            return null;
        }
    }

    private static function buildWithSpreadsheet(array $sheets): ?string
    {
        try {
            $autoload = defined('APPROOT') ? APPROOT . '/../vendor/autoload.php' : '';
            if ($autoload !== '' && is_file($autoload)) {
                require_once $autoload;
            }
            if (!class_exists('\\PhpOffice\\PhpSpreadsheet\\Spreadsheet')
                || !class_exists('\\PhpOffice\\PhpSpreadsheet\\Writer\\Xlsx')) {
                return null;
            }
            if (!class_exists('XlsxWriter') && defined('APPROOT')
                && is_file(APPROOT . '/libraries/XlsxWriter.php')) {
                require_once APPROOT . '/libraries/XlsxWriter.php';
            }
            $names = class_exists('XlsxWriter')
                ? XlsxWriter::uniqueSheetNames(array_map(fn($sh) => (string)($sh['name'] ?? 'Sheet'), $sheets))
                : array_map(fn($sh) => mb_substr((string)($sh['name'] ?? 'Sheet'), 0, 31), $sheets);

            $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            // Arial بمحارف عربية حتى لا يظهر العربي مربعات ببعض النسخ
            $defaultFont = $book->getDefaultStyle()->getFont();
            $defaultFont->setName('Arial')->setSize(11);
            if (method_exists($defaultFont, 'setCharset')) {
                $defaultFont->setCharset(178);
            }
            $book->getDefaultStyle()->getAlignment()
                ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)
                ->setWrapText(true);
            foreach (array_values($sheets) as $si => $sh) {
                $sheet = $si === 0 ? $book->getActiveSheet() : $book->createSheet();
                $sheet->setTitle($names[$si]);
                // اتجاه الورقة من اليمين لليسار مثل ملف الحصر الأصلي
                if (method_exists($sheet, 'setRightToLeft')) {
                    $sheet->setRightToLeft(true);
                }
                $rows = is_array($sh['rows'] ?? null) ? $sh['rows'] : [];
                foreach ($rows as $ri => $row) {
                    foreach (array_values((array)$row) as $ci => $val) {
                        if ($val === '' || $val === null) continue;
                        // نوع صريح حتى لا تُفسَّر النصوص البادئة بـ = كصيغ
                        $sheet->setCellValueExplicit(
                            [$ci + 1, $ri + 1],
                            $val,
                            (is_int($val) || is_float($val))
                                ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
                                : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                        );
                    }
                }
                $headerRow = isset($sh['header_row']) ? (int)$sh['header_row'] : 1;
                $headerRow = max(0, min($headerRow, max(1, count($rows))));
                $colCount = $headerRow > 0 ? count($rows[$headerRow - 1] ?? []) : 0;
                if ($colCount > 0) {
                    $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colCount);
                    $head = $sheet->getStyle('A' . $headerRow . ':' . $lastCol . $headerRow);
                    $head->getFont()->setBold(true);
                    $head->getFill()
                        ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('DCE6F1');
                    $head->getAlignment()
                        ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
                        ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)
                        ->setWrapText(true);
                    $sheet->getRowDimension($headerRow)->setRowHeight(30);
                    $sheet->freezePane('A' . ($headerRow + 1));
                    if (($sh['filter'] ?? true) !== false && count($rows) > $headerRow) {
                        $sheet->setAutoFilter('A' . $headerRow . ':' . $lastCol . count($rows));
                    }
                }
                $autoWidths = class_exists('XlsxWriter')
                    ? XlsxWriter::autoWidths($rows, (array)($sh['widths'] ?? []))
                    : (array)($sh['widths'] ?? []);
                foreach ($autoWidths as $i => $w) {
                    $sheet->getColumnDimensionByColumn($i + 1)->setWidth((float)$w);
                }
            }
            $book->setActiveSheetIndex(0);
            $tmp = tempnam(sys_get_temp_dir(), 'census_');
            if ($tmp === false) return null;
            try {
                (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($tmp);
                $bytes = file_get_contents($tmp);
                return ($bytes === false || $bytes === '') ? null : $bytes;
            } finally {
                if (is_file($tmp)) @unlink($tmp);
                $book->disconnectWorksheets();
            }
        } catch (Throwable $e) {
            return null;
        }
    }
}
