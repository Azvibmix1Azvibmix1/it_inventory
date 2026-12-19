<?php

/**
 * إرسال تصديرات Excel بشكل موحّد وآمن لكل الموقع:
 * XLSX حقيقي (RTL افتراضياً، عناوين مظللة، عروض أعمدة، فلتر،
 * تجميد صف العناوين) عبر CensusExcelExport/XlsxWriter، وإن تعذّر
 * بناء XLSX (لا zip) يسقط إلى CSV بترميز UTF-8 مع BOM وفاصلة
 * منقوطة وسطر sep=; حتى يفتحه Excel بأي لغة بدون انهيار الأعمدة.
 *
 * ملفات إعادة الاستيراد (قالب الأصول): مرّر $sepDirective=false
 * حتى يبقى صف العناوين أول سطر كما يتوقعه المستورِد، مع فاصلة
 * منقوطة يكتشفها قارئ CSV بالموقع تلقائياً.
 */
class ExcelExport
{
    /**
     * يبني XLSX من أوراق: كل ورقة
     * ['name'=>..., 'rows'=>..., 'widths'=>..., 'filter'=>bool,
     *  'header_row'=>int] وheader_row رقم صف العناوين (1 افتراضياً،
     * 0 = بلا صف عناوين) لصفحات فيها صفوف عنوان/بيانات قبل الجدول.
     */
    public static function build(array $sheets, bool $rtl = true): ?string
    {
        if ($sheets === []) {
            return null;
        }
        try {
            if ($rtl) {
                // CensusExcelExport: PhpSpreadsheet إن وُجدت vendor
                // وإلا الكاتب الأصلي، وRTL دائماً مثل ملف الحصر.
                if (!class_exists('CensusExcelExport') && defined('APPROOT')
                    && is_file(APPROOT . '/libraries/CensusExcelExport.php')) {
                    require_once APPROOT . '/libraries/CensusExcelExport.php';
                }
                if (class_exists('CensusExcelExport')) {
                    $xlsx = CensusExcelExport::buildXlsx($sheets);
                    if ($xlsx !== null) {
                        return $xlsx;
                    }
                }
            }
            if (!class_exists('XlsxWriter') && defined('APPROOT')
                && is_file(APPROOT . '/libraries/XlsxWriter.php')) {
                require_once APPROOT . '/libraries/XlsxWriter.php';
            }
            return class_exists('XlsxWriter')
                ? XlsxWriter::buildSheets($sheets, $rtl)
                : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * يرسل الأوراق XLSX، أو CSV احتياطياً من $csvRows إن مُرّرت
     * وإلا بتسطيح الأوراق (اسم الورقة ثم صفوفها) عند تعددها.
     * لا يرجع أبداً (exit بعد الإرسال).
     */
    public static function sendSheets(
        array $sheets,
        string $fileBase,
        bool $rtl = true,
        ?array $csvRows = null,
        bool $sepDirective = true
    ): void {
        self::send(self::build($sheets, $rtl), $sheets, $fileBase, $csvRows, $sepDirective);
    }

    /**
     * مثل sendSheets لكن بملف مبني مسبقاً بـ build()، لمن يحتاج
     * معرفة الصيغة (XLSX/CSV) قبل الإرسال مثل تسجيل الحركة.
     */
    public static function send(
        ?string $xlsx,
        array $sheets,
        string $fileBase,
        ?array $csvRows = null,
        bool $sepDirective = true
    ): void {
        if ($xlsx !== null) {
            self::sendBytes(
                $xlsx,
                self::cleanBase($fileBase) . '.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
        }
        self::sendCsv(
            $csvRows ?? self::flattenSheets($sheets),
            $fileBase,
            $sepDirective
        );
    }

    /** CSV بفاصلة منقوطة + BOM (+ سطر sep=; اختيارياً). لا يرجع أبداً. */
    public static function sendCsv(array $rows, string $fileBase, bool $sepDirective = true): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="'
            . self::cleanBase($fileBase) . '.csv"');
        header('Pragma: no-cache');
        header('Expires: 0');
        $out = fopen('php://output', 'w');
        // BOM ليعرف Excel أن الترميز UTF-8 فلا يتشوه العربي،
        // وsep=; ليقسّم الأعمدة بالفاصلة المنقوطة بأي لغة واجهة.
        fwrite($out, "\xEF\xBB\xBF" . ($sepDirective ? "sep=;\r\n" : ''));
        foreach ($rows as $row) {
            fputcsv($out, self::safeRow(array_values((array)$row)), ';', '"', '');
        }
        fclose($out);
        exit;
    }

    private static function sendBytes(string $bytes, string $filename, string $type): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $type);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($bytes));
        header('Pragma: no-cache');
        header('Expires: 0');
        echo $bytes;
        exit;
    }

    /** تسطيح الأوراق لCSV: ورقة واحدة صفوفها فقط، ومتعددة باسم كل ورقة قبلها */
    private static function flattenSheets(array $sheets): array
    {
        $sheets = array_values($sheets);
        if (count($sheets) === 1) {
            return array_values((array)($sheets[0]['rows'] ?? []));
        }
        $rows = [];
        foreach ($sheets as $sheet) {
            $rows[] = [(string)($sheet['name'] ?? '')];
            foreach ((array)($sheet['rows'] ?? []) as $row) {
                $rows[] = array_values((array)$row);
            }
            $rows[] = [];
        }
        return $rows;
    }

    /** حماية من حقن الصيغ: خلية تبدأ بـ = + - @ تظهر كنص لا كصيغة */
    private static function safeRow(array $row): array
    {
        return array_map(function ($v) {
            return (is_string($v) && $v !== '' && str_contains("=+-@\t\r", $v[0]))
                ? "'" . $v : $v;
        }, $row);
    }

    private static function cleanBase(string $base): string
    {
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim($base)) ?? '';
        $base = trim($base, '._-');
        return $base !== '' ? $base : 'export_' . date('Y-m-d');
    }
}
