<?php

/**
 * قارئ XLSX أصلي بدون مكتبات: ZipArchive + SimpleXML.
 * يقرأ كل الأوراق أو الورقة النشطة، النصوص المشتركة والمضمنة،
 * القيم المخزنة للصيغ، ويحوّل التواريخ من الرقم التسلسلي.
 */
class XlsxReader
{
    /** @return array<string,array<int,array<int,string>>> اسم الورقة => صفوفها */
    public static function readAllSheets(string $path): array
    {
        return self::read($path, true)['sheets'];
    }

    /** صفوف الورقة النشطة (أو الأولى) */
    public static function readActiveSheet(string $path): array
    {
        $sheets = self::read($path, false)['sheets'];
        return $sheets === [] ? [] : (array_values($sheets)[0] ?? []);
    }

    /**
     * كل الأوراق مع اسم الورقة النشطة، لمن يحتاج معرفة بنية الملف
     * (مثل كشف ملفات المعامل متعددة الأوراق) دون فقدان الورقة النشطة.
     * @return array{sheets: array<string,array>, active: string}
     */
    public static function readWorkbook(string $path): array
    {
        $result = self::read($path, true);
        $names  = array_keys($result['sheets']);
        $active = ($result['active_name'] ?? '') !== '' ? $result['active_name'] : ($names[$result['active_index']] ?? ($names[0] ?? ''));
        return ['sheets' => $result['sheets'], 'active' => $active];
    }

    private static function read(string $path, bool $all): array
    {
        $empty = ['sheets' => [], 'active_index' => 0, 'active_name' => ''];
        if (!class_exists('ZipArchive') || !class_exists('SimpleXMLElement')) {
            return $empty;
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return $empty;
        }
        try {
            $workbook = self::xlsxXml($zip, 'xl/workbook.xml');
            if ($workbook === null) return $empty;
            $date1904 = false;
            foreach (self::xlsxQuery($workbook, '//m:workbookPr') as $pr) {
                $date1904 = in_array(strtolower((string)($pr['date1904'] ?? '')), ['1','true'], true);
            }
            $activeTab = 0;
            foreach (self::xlsxQuery($workbook, '//m:workbookView') as $view) {
                $activeTab = max(0, (int)($view['activeTab'] ?? 0));
                break;
            }
            $sheetEls = self::xlsxQuery($workbook, '//m:sheets/m:sheet');
            if ($sheetEls === []) return $empty;
            $activeTab = min($activeTab, count($sheetEls) - 1);
            if (!$all) {
                $sheetEls = [$sheetEls[$activeTab]];
            }
            $relsMap = [];
            $rels = self::xlsxXml($zip, 'xl/_rels/workbook.xml.rels');
            if ($rels !== null) {
                foreach (self::xlsxQuery($rels, '//m:Relationship') as $rel) {
                    $target = ltrim((string)($rel['Target'] ?? ''), '/');
                    $relsMap[(string)($rel['Id'] ?? '')] = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                }
            }
            $shared = [];
            $sharedXml = self::xlsxXml($zip, 'xl/sharedStrings.xml');
            if ($sharedXml !== null) {
                foreach (self::xlsxQuery($sharedXml, '//m:si') as $si) {
                    $shared[] = self::xlsxText($si);
                    if (count($shared) >= 100000) break;
                }
            }
            $dateStyles = self::xlsxDateStyles($zip);
            $out = [];
            $activeName = '';
            foreach ($sheetEls as $idx => $sheetEl) {
                $name = trim((string)($sheetEl['name'] ?? ''));
                if ($name === '') $name = 'Sheet' . ($idx + 1);
                $rid = '';
                $cands = array_unique(array_filter([
                    $workbook->getNamespaces(true)['r'] ?? null,
                    $sheetEl->getNamespaces(true)['r'] ?? null,
                    'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
                ]));
                foreach ($cands as $ns) {
                    $rid = (string)($sheetEl->attributes($ns)['id'] ?? '');
                    if ($rid !== '') break;
                }
                $sheetPath = $relsMap[$rid] ?? null;
                if ($sheetPath === null || $zip->locateName($sheetPath) === false) {
                    $sheetPath = 'xl/worksheets/sheet' . ($idx + 1) . '.xml';
                }
                $sheet = self::xlsxXml($zip, $sheetPath);
                if ($sheet === null) continue;
                $rows = [];
                foreach (self::xlsxQuery($sheet, '//m:sheetData/m:row') as $rowEl) {
                    $rowNum = (int)($rowEl['r'] ?? (count($rows) + 1));
                    if ($rowNum < 1) continue;
                    if ($rowNum > 5100) break;
                    $cells = [];
                    foreach (self::xlsxQuery($rowEl, 'm:c') as $c) {
                        $col = self::xlsxColIndex((string)($c['r'] ?? ''));
                        if ($col < 0 || $col > 40) continue;
                        $cells[$col] = self::xlsxCellValue($c, $shared, $dateStyles, $date1904);
                    }
                    if ($cells === []) { $rows[$rowNum] = []; continue; }
                    $line = array_fill(0, max(array_keys($cells)) + 1, '');
                    foreach ($cells as $i => $v) $line[$i] = $v;
                    $rows[$rowNum] = $line;
                }
                ksort($rows);
                $rows = array_values($rows);
                while ($rows !== [] && count(array_filter($rows[0], fn($v) => trim((string)$v) !== '')) === 0) array_shift($rows);
                while ($rows !== [] && count(array_filter(end($rows), fn($v) => trim((string)$v) !== '')) === 0) array_pop($rows);
                // أسماء مكررة (نادر): أضف لاحقة حتى لا تضيع ورقة
                $key = $name; $n = 2;
                while (isset($out[$key])) { $key = $name . ' (' . $n++ . ')'; }
                $out[$key] = $rows;
                if (($all && $idx === $activeTab) || (!$all && $activeName === '')) $activeName = $key;
            }
            return ['sheets' => $out, 'active_index' => $all ? $activeTab : 0, 'active_name' => $activeName];
        } catch (Throwable $e) {
            return $empty;
        } finally {
            $zip->close();
        }
    }

    /** قراءة XML من داخل ملف XLSX مع حد حجم وحماية من الكيانات الخارجية */
    private static function xlsxXml(ZipArchive $zip, string $name): ?SimpleXMLElement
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
    private static function xlsxQuery(SimpleXMLElement $el, string $expr): array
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
    private static function xlsxText(SimpleXMLElement $el): string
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
                $out .= self::xlsxText($child);
            }
        }
        return $out;
    }

    /** مؤشر عمود صفري من مرجع خلية مثل BC12 */
    private static function xlsxColIndex(string $ref): int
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
    private static function xlsxDateStyles(ZipArchive $zip): array
    {
        $styles = self::xlsxXml($zip, 'xl/styles.xml');
        if ($styles === null) {
            return [];
        }
        $custom = [];
        foreach (self::xlsxQuery($styles, '//m:numFmts/m:numFmt') as $fmt) {
            $custom[(int)($fmt['numFmtId'] ?? 0)] = (string)($fmt['formatCode'] ?? '');
        }
        $builtinDate = [14,15,16,17,18,19,20,21,22,27,28,29,30,31,32,33,34,35,36,45,46,47,50,57];
        $dateStyles = [];
        $xfs = self::xlsxQuery($styles, '//m:cellXfs/m:xf');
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

    private static function xlsxCellValue(SimpleXMLElement $c, array $shared, array $dateStyles, bool $date1904): string
    {
        $type = (string)($c['t'] ?? 'n');

        if ($type === 'inlineStr') {
            foreach (self::xlsxQuery($c, 'm:is') as $is) {
                return self::xlsxText($is);
            }
            return '';
        }

        $v = null;
        foreach (self::xlsxQuery($c, 'm:v') as $vEl) {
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
                    return self::excelSerialToDate((float)$v, $date1904);
                }
                // أعداد صحيحة مخزنة كعشرية: 123.0 تصبح 123
                if (preg_match('/^-?\d+\.0+$/', $v)) {
                    return substr($v, 0, strpos($v, '.'));
                }
                return $v;
        }
    }

    /** تحويل الرقم التسلسلي لتاريخ Excel إلى Y-m-d */
    private static function excelSerialToDate(float $serial, bool $date1904 = false): string
    {
        if ($serial <= 0) {
            return '';
        }
        $base = $date1904 ? '1904-01-01' : '1899-12-30';
        $days = (int)floor($serial);
        $ts = strtotime($base . ' +' . $days . ' days');
        return $ts ? date('Y-m-d', $ts) : '';
    }
}
