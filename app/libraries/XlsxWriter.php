<?php

/**
 * كاتب XLSX أصلي بدون مكتبات: ZipArchive + XML مضمّن (inline strings).
 * بديل آمن عند غياب PhpSpreadsheet؛ يعيد null إن لم تتوفر إضافة zip
 * أو فشل البناء، فيسقط المستدعي إلى CSV.
 *
 * الأمان: كل الخلايا النصية inlineStr (لا تُفسَّر كصيغ أبداً حتى لو
 * بدأت بـ = أو +)، وتُنظَّف من محارف XML غير الصالحة.
 */
class XlsxWriter
{
    /**
     * يبني ملف xlsx من صفوف (الصف الأول عناوين) ويعيد محتواه الثنائي.
     *
     * @param array<int,array<int,string|int|float|null>> $rows
     * @param array<int,int|float> $widths عرض كل عمود بوحدات Excel
     */
    public static function build(array $rows, array $widths = [], string $sheetName = 'Sheet1', bool $rtl = false): ?string
    {
        return self::buildSheets([
            ['name' => $sheetName, 'rows' => $rows, 'widths' => $widths],
        ], $rtl);
    }

    /**
     * يبني ملف xlsx متعدد الأوراق ويعيد محتواه الثنائي.
     * أسماء الأوراق تُنظَّف (<=31 حرفاً، بدون رموز ممنوعة) وتُجعَل فريدة.
     *
     * @param array<int,array{name:string,rows:array,widths?:array,filter?:bool,header_row?:int}> $sheets
     */
    public static function buildSheets(array $sheets, bool $rtl = false): ?string
    {
        if (!class_exists('ZipArchive') || $sheets === []) {
            return null;
        }
        $sheets = array_values($sheets);
        $names = self::uniqueSheetNames(array_map(
            fn($sh) => (string)($sh['name'] ?? 'Sheet'),
            $sheets
        ));
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($tmp === false) {
            return null;
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return null;
            }
            $zip->addFromString('[Content_Types].xml', self::contentTypesXml(count($sheets)));
            $zip->addFromString('_rels/.rels', self::rootRelsXml());
            $zip->addFromString('xl/workbook.xml', self::workbookXml($names));
            $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml(count($sheets)));
            $zip->addFromString('xl/styles.xml', self::stylesXml());
            foreach ($sheets as $i => $sh) {
                $zip->addFromString(
                    'xl/worksheets/sheet' . ($i + 1) . '.xml',
                    self::sheetXml(
                        is_array($sh['rows'] ?? null) ? $sh['rows'] : [],
                        is_array($sh['widths'] ?? null) ? $sh['widths'] : [],
                        $rtl,
                        ($sh['filter'] ?? true) !== false,
                        isset($sh['header_row']) ? (int)$sh['header_row'] : 1
                    )
                );
            }
            if (!$zip->close()) {
                return null;
            }
            $bytes = file_get_contents($tmp);
            return ($bytes === false || $bytes === '') ? null : $bytes;
        } catch (Throwable $e) {
            return null;
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /**
     * تنظيف أسماء الأوراق وجعلها فريدة (Excel يرفض التكرار
     * بدون حساسية لحالة الأحرف، والحد 31 حرفاً).
     *
     * @param array<int,string> $names
     * @return array<int,string>
     */
    public static function uniqueSheetNames(array $names): array
    {
        $used = [];
        $out = [];
        foreach ($names as $name) {
            $base = self::cleanSheetName((string)$name);
            $candidate = $base;
            $n = 2;
            while (isset($used[mb_strtolower($candidate)])) {
                $suffix = ' (' . $n . ')';
                $candidate = mb_substr($base, 0, 31 - mb_strlen($suffix)) . $suffix;
                $n++;
            }
            $used[mb_strtolower($candidate)] = true;
            $out[] = $candidate;
        }
        return $out;
    }

    private static function cleanSheetName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name));
        $name = trim($name, " \t'");
        if ($name === '') {
            $name = 'Sheet1';
        }
        if (mb_strtolower($name) === 'history') {
            $name = 'History (campus)';
        }
        return mb_substr($name, 0, 31);
    }

    private static function esc(string $v): string
    {
        // إزالة محارف التحكم غير الصالحة في XML 1.0
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
        if (mb_strlen($v) > 32767) {
            $v = mb_substr($v, 0, 32767);
        }
        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function colLetter(int $idx): string
    {
        $s = '';
        $n = $idx + 1;
        while ($n > 0) {
            $n--;
            $s = chr(65 + ($n % 26)) . $s;
            $n = intdiv($n, 26);
        }
        return $s;
    }

    private static function sheetXml(array $rows, array $widths, bool $rtl, bool $autoFilter = true, int $headerRow = 1): string
    {
        $colCount = 0;
        foreach ($rows as $r) {
            $colCount = max($colCount, count((array)$r));
        }
        $lastCol = $colCount > 0 ? self::colLetter($colCount - 1) : 'A';
        $lastRow = max(1, count($rows));

        $headerRow = max(0, min($headerRow, max(1, count($rows))));
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"'
            . ($rtl ? ' rightToLeft="1"' : '') . '>';
        if ($headerRow > 0) {
            // تجميد ما فوق صف العناوين والعناوين نفسها
            $xml .= '<pane ySplit="' . $headerRow . '" topLeftCell="A' . ($headerRow + 1)
                . '" activePane="bottomLeft" state="frozen"/>'
                . '<selection pane="bottomLeft" activeCell="A' . ($headerRow + 1)
                . '" sqref="A' . ($headerRow + 1) . '"/>';
        }
        $xml .= '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>';

        if ($widths !== []) {
            $xml .= '<cols>';
            foreach (array_values($widths) as $i => $w) {
                $w = max(6, min(60, (float)$w));
                $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        foreach (array_values($rows) as $ri => $row) {
            $rowNum = $ri + 1;
            $xml .= ($headerRow > 0 && $rowNum === $headerRow)
                ? '<row r="' . $rowNum . '" ht="30" customHeight="1">'
                : '<row r="' . $rowNum . '">';
            foreach (array_values((array)$row) as $ci => $val) {
                $ref = self::colLetter($ci) . $rowNum;
                $style = ($headerRow > 0 && $rowNum === $headerRow) ? ' s="1"' : '';
                if ($val === null || $val === '') {
                    continue;
                }
                if (is_int($val) || is_float($val)) {
                    $xml .= '<c r="' . $ref . '"' . $style . '><v>' . $val . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '"' . $style . ' t="inlineStr"><is><t xml:space="preserve">'
                        . self::esc((string)$val) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';
        if ($autoFilter && $headerRow > 0 && $colCount > 0 && $lastRow > $headerRow) {
            $xml .= '<autoFilter ref="A' . $headerRow . ':' . $lastCol . $lastRow . '"/>';
        }
        $xml .= '</worksheet>';
        return $xml;
    }

    private static function contentTypesXml(int $sheetCount = 1): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
        for ($i = 1; $i <= max(1, $sheetCount); $i++) {
            $xml .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $xml .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
        return $xml;
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    /** @param array<int,string> $sheetNames أسماء منظفة وفريدة */
    private static function workbookXml(array $sheetNames): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>';
        foreach (array_values($sheetNames) as $i => $name) {
            $xml .= '<sheet name="' . self::esc($name) . '" sheetId="' . ($i + 1)
                . '" r:id="rId' . ($i + 1) . '"/>';
        }
        $xml .= '</sheets></workbook>';
        return $xml;
    }

    private static function workbookRelsXml(int $sheetCount = 1): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        for ($i = 1; $i <= max(1, $sheetCount); $i++) {
            $xml .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $xml .= '<Relationship Id="rId' . (max(1, $sheetCount) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
        return $xml;
    }

    private static function stylesXml(): string
    {
        // xf رقم 1 = عناوين عريضة بخلفية فاتحة وحد سفلي
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCE6F1"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="thin"><color auto="1"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            . '<alignment horizontal="center" vertical="center" wrapText="1"/></xf></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
