<?php

/**
 * قارئ XLSX أصلي بدون مكتبات: SimpleXML + فتح ZIP.
 * فتح ZIP يتم بـ ZipArchive إن وُجدت إضافة zip، وإلا بقارئ ZIP يدوي
 * (فهرس مركزي + stored/deflate عبر zlib) حتى يعمل الاستيراد حتى لو
 * إضافة zip معطلة بـ XAMPP — مثل ما يعمل التصدير بالكاتب الأصلي.
 * يقرأ كل الأوراق أو الورقة النشطة، النصوص المشتركة والمضمنة،
 * القيم المخزنة للصيغ، ويحوّل التواريخ من الرقم التسلسلي.
 */
class XlsxReader
{
    /** آخر سبب فشل: '' أو corrupt أو needs_zip أو no_simplexml أو truncated */
    private static string $lastError = '';

    /**
     * تحذيرات آخر قراءة (أكواد): truncated_rows / truncated_columns /
     * truncated_shared_strings / part_too_large / hidden_sheets_skipped.
     * أي قطع (truncation) يعني lastError='truncated' ولا تُرجع أوراق
     * جزئية أبداً، حتى لا يستورد المستدعي نصف ملف بصمت.
     * @var array<int,string>
     */
    private static array $lastWarnings = [];

    /** عدد الأوراق المخفية المتخطاة بآخر قراءة */
    private static int $hiddenSkipped = 0;

    // حدود أمان مرفوعة عن السابق (5100 صف / 40 عمود / 100 ألف نص):
    // ملف الرفع نفسه محدود بـ10MB عند المستوردين، وجزء XML بـ20MB،
    // فهذه الحدود ضد ملفات مصممة للإنهاك لا ضد ملفات حصر حقيقية.
    private const MAX_ROWS = 20000;
    private const MAX_COL = 127; // العمود رقم 128 (index صفري)
    private const MAX_SHARED_STRINGS = 500000;
    private const MAX_PART_BYTES = 20 * 1024 * 1024;

    public static function lastError(): string
    {
        return self::$lastError;
    }

    /** @return array<int,string> أكواد تحذيرات آخر قراءة */
    public static function lastWarnings(): array
    {
        return self::$lastWarnings;
    }

    public static function hiddenSheetsSkipped(): int
    {
        return self::$hiddenSkipped;
    }

    private static function warn(string $code): void
    {
        if (!in_array($code, self::$lastWarnings, true)) {
            self::$lastWarnings[] = $code;
        }
        if (str_starts_with($code, 'truncated_') || $code === 'part_too_large') {
            self::$lastError = 'truncated';
        }
    }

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
        self::$lastError = '';
        self::$lastWarnings = [];
        self::$hiddenSkipped = 0;
        $empty = ['sheets' => [], 'active_index' => 0, 'active_name' => ''];
        if (!class_exists('SimpleXMLElement')) {
            self::$lastError = 'no_simplexml';
            return $empty;
        }
        $pkg = self::openPackage($path);
        if ($pkg === null) {
            if (self::$lastError === '') {
                self::$lastError = 'corrupt';
            }
            return $empty;
        }
        try {
            $workbook = self::xlsxXml($pkg, 'xl/workbook.xml');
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
            // الأوراق المخفية (hidden/veryHidden) لا تُستورد أبداً:
            // غالباً قوائم/حسابات داخلية، واستيرادها يزرع بيانات وهمية.
            $visible = [];
            foreach ($sheetEls as $i => $el) {
                $state = strtolower(trim((string)($el['state'] ?? 'visible')));
                if ($state === 'hidden' || $state === 'veryhidden') {
                    self::$hiddenSkipped++;
                    continue;
                }
                $visible[$i] = $el;
            }
            if (self::$hiddenSkipped > 0) {
                self::warn('hidden_sheets_skipped');
            }
            if ($visible === []) {
                self::$lastError = 'corrupt';
                return $empty;
            }
            if (!$all) {
                // الورقة النشطة إن كانت ظاهرة، وإلا أول ورقة ظاهرة
                $pick = isset($visible[$activeTab]) ? $activeTab : array_key_first($visible);
                $sheetEls = [$pick => $visible[$pick]];
                $activeTab = $pick;
            } else {
                $sheetEls = $visible;
            }
            $relsMap = [];
            $rels = self::xlsxXml($pkg, 'xl/_rels/workbook.xml.rels');
            if ($rels !== null) {
                foreach (self::xlsxQuery($rels, '//m:Relationship') as $rel) {
                    $target = rawurldecode(ltrim((string)($rel['Target'] ?? ''), '/'));
                    $relsMap[(string)($rel['Id'] ?? '')] = self::normalizePackagePath(
                        str_starts_with($target, 'xl/') ? $target : 'xl/' . $target
                    );
                }
            }
            $shared = [];
            $sharedXml = self::xlsxXml($pkg, 'xl/sharedStrings.xml');
            if ($sharedXml !== null) {
                foreach (self::xlsxQuery($sharedXml, '//m:si') as $si) {
                    if (count($shared) >= self::MAX_SHARED_STRINGS) {
                        self::warn('truncated_shared_strings');
                        break;
                    }
                    $shared[] = self::xlsxText($si);
                }
            }
            // نصوص مشتركة أضخم من الحد: خلاياها كانت ستفرغ بصمت
            if (self::$lastError === 'truncated') return $empty;
            $dateStyles = self::xlsxDateStyles($pkg);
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
                if ($sheetPath === null || !self::packageHas($pkg, $sheetPath)) {
                    $sheetPath = 'xl/worksheets/sheet' . ($idx + 1) . '.xml';
                }
                $sheet = self::xlsxXml($pkg, $sheetPath);
                if ($sheet === null) continue;
                $rows = [];
                foreach (self::xlsxQuery($sheet, '//m:sheetData/m:row') as $rowEl) {
                    $rowNum = (int)($rowEl['r'] ?? (count($rows) + 1));
                    if ($rowNum < 1) continue;
                    if ($rowNum > self::MAX_ROWS) {
                        // لا break صامت: صفوف لاحقة قد تكون أبكر ترتيباً،
                        // والقطع خطأ صريح يوقف الاستيراد كله تحت
                        self::warn('truncated_rows');
                        continue;
                    }
                    $cells = [];
                    foreach (self::xlsxQuery($rowEl, 'm:c') as $c) {
                        $col = self::xlsxColIndex((string)($c['r'] ?? ''));
                        if ($col > self::MAX_COL) {
                            self::warn('truncated_columns');
                            continue;
                        }
                        if ($col < 0) continue;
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
            if (self::$lastError === 'truncated') {
                // لا أوراق جزئية: المستدعي يرى خطأ واضحاً بدل نصف ملف
                return $empty;
            }
            if ($out !== []) {
                self::$lastError = '';
                if ($activeName === '') {
                    // النشطة كانت مخفية: أول ورقة ظاهرة هي الفعالة
                    $activeName = (string)array_key_first($out);
                }
            } elseif (self::$lastError === '') {
                self::$lastError = 'corrupt';
            }
            return ['sheets' => $out, 'active_index' => $all ? $activeTab : 0, 'active_name' => $activeName];
        } catch (Throwable $e) {
            if (self::$lastError === '') {
                self::$lastError = 'corrupt';
            }
            return $empty;
        } finally {
            if (($pkg['zip'] ?? null) instanceof ZipArchive) {
                $pkg['zip']->close();
            }
        }
    }

    // ---------- فتح حزمة ZIP: ZipArchive إن وُجدت، وإلا يدوياً ----------

    /**
     * @return array{zip:?ZipArchive,bytes:?string,entries:array<string,array>}|null
     */
    private static function openPackage(string $path): ?array
    {
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($path) === true) {
                return ['zip' => $zip, 'bytes' => null, 'entries' => []];
            }
            // فشل ZipArchive لا يعني النهاية: جرّب القارئ اليدوي تحت
        }
        if (!is_file($path)) {
            return null;
        }
        $size = filesize($path);
        if ($size === false || $size < 22 || $size > 64 * 1024 * 1024) {
            return null;
        }
        $bytes = file_get_contents($path);
        if ($bytes === false || strlen($bytes) < 22) {
            return null;
        }
        $entries = self::parseCentralDirectory($bytes);
        if ($entries === []) {
            $entries = self::parseLocalHeaders($bytes);
        }
        if ($entries === []) {
            return null;
        }
        return ['zip' => null, 'bytes' => $bytes, 'entries' => $entries];
    }

    private static function packageHas(array $pkg, string $name): bool
    {
        if (($pkg['zip'] ?? null) instanceof ZipArchive) {
            return $pkg['zip']->locateName($name) !== false;
        }
        return isset($pkg['entries'][$name]);
    }

    /** محتوى جزء من الحزمة مع حد حجم 20MB لكل جزء XML */
    private static function packageGet(array $pkg, string $name): ?string
    {
        if (($pkg['zip'] ?? null) instanceof ZipArchive) {
            $idx = $pkg['zip']->locateName($name);
            if ($idx === false) {
                return null;
            }
            $stat = $pkg['zip']->statIndex($idx);
            if ($stat === false) {
                return null;
            }
            if ((int)($stat['size'] ?? 0) > self::MAX_PART_BYTES) {
                // جزء ضخم (ورقة/نصوص مشتركة) لا يُتخطى بصمت فيفرغ خلايا
                self::warn('part_too_large');
                return null;
            }
            $data = $pkg['zip']->getFromIndex($idx);
            if ($data === false
                && (!in_array((int)($stat['comp_method'] ?? 0), [0, 8], true)
                    || (int)($stat['encryption_method'] ?? 0) !== 0)) {
                self::$lastError = 'needs_zip';
            }
            return $data === false ? null : $data;
        }
        $meta = $pkg['entries'][$name] ?? null;
        if ($meta === null || !is_string($pkg['bytes'] ?? null)) {
            return null;
        }
        if ((int)$meta['uncomp'] > self::MAX_PART_BYTES) {
            self::warn('part_too_large');
            return null;
        }
        return self::extractEntry($pkg['bytes'], $meta);
    }

    /**
     * فك جزء واحد من أرشيف ZIP يدوياً: stored (0) أو deflate (8)
     * عبر gzinflate. الأحجام والـ CRC من الفهرس المركزي، فتشتغل
     * الملفات ذات واصف البيانات (data descriptor) بعد.
     */
    private static function extractEntry(string $bytes, array $meta): ?string
    {
        if (((int)$meta['flags'] & 0x1) !== 0) {
            self::$lastError = 'needs_zip'; // ملف مشفر
            return null;
        }
        $offset = (int)$meta['offset'];
        if ($offset < 0 || $offset + 30 > strlen($bytes)
            || substr($bytes, $offset, 4) !== "PK\x03\x04") {
            self::$lastError = 'corrupt';
            return null;
        }
        $local = unpack(
            'Vsig/vverNeed/vflags/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen',
            substr($bytes, $offset, 30)
        );
        if ($local === false) {
            self::$lastError = 'corrupt';
            return null;
        }
        $dataStart = $offset + 30 + (int)$local['nameLen'] + (int)$local['extraLen'];
        $compSize  = (int)$meta['comp'];
        if ($dataStart < 0 || $compSize < 0 || $dataStart + $compSize > strlen($bytes)) {
            self::$lastError = 'corrupt';
            return null;
        }
        $data = substr($bytes, $dataStart, $compSize);
        $method = (int)$meta['method'];
        if ($method === 0) {
            $out = $data;
        } elseif ($method === 8) {
            if (!function_exists('gzinflate') && !function_exists('inflate_init')) {
                self::$lastError = 'needs_zip'; // لا zlib ولا zip
                return null;
            }
            $limit = 20 * 1024 * 1024 + 1;
            $out = function_exists('gzinflate') ? @gzinflate($data, $limit) : false;
            if ($out === false && function_exists('gzuncompress')) {
                $out = @gzuncompress($data, $limit); // deflate مغلف بـ zlib
            }
            if ($out === false && function_exists('inflate_init')) {
                $ctx = @inflate_init(ZLIB_ENCODING_RAW);
                $out = $ctx !== false ? @inflate_add($ctx, $data, ZLIB_FINISH) : false;
            }
            if ($out === false) {
                self::$lastError = 'corrupt';
                return null;
            }
        } else {
            // ضغط غير مدعوم يدوياً (bzip2/lzma...): إضافة zip قد تقراه
            self::$lastError = 'needs_zip';
            return null;
        }
        if (strlen($out) > 20 * 1024 * 1024
            || ((int)$meta['uncomp'] > 0 && strlen($out) !== (int)$meta['uncomp'])
            || ((int)$meta['crc'] !== 0 && (crc32($out) & 0xFFFFFFFF) !== (int)$meta['crc'])) {
            self::$lastError = 'corrupt';
            return null;
        }
        return $out;
    }

    /**
     * قراءة الفهرس المركزي (مع ZIP64 وإزاحة البادئة إن وُجدت).
     * @return array<string,array> اسم الجزء => بياناته
     */
    private static function parseCentralDirectory(string $bytes): array
    {
        $len = strlen($bytes);
        $tailLen = min($len, 65557); // نهاية الفهرس + تعليق حتى 64KB
        $tailStart = $len - $tailLen;
        $eocdPos = -1;
        $eocd = null;
        for ($i = $len - 22; $i >= $tailStart; $i--) {
            if (substr($bytes, $i, 4) !== "PK\x05\x06") {
                continue;
            }
            $cand = unpack('Vsig/vdisk/vcdDisk/ventriesDisk/ventries/VcdSize/VcdOffset/vcommentLen', substr($bytes, $i, 22));
            if ($cand !== false && $i + 22 + (int)$cand['commentLen'] === $len) {
                $eocdPos = $i;
                $eocd = $cand;
                break;
            }
        }
        if ($eocd === null) {
            return [];
        }
        $entriesTotal = (int)$eocd['entries'];
        $cdSize = (int)$eocd['cdSize'];
        $cdOffset = (int)$eocd['cdOffset'];
        if ((int)$eocd['disk'] !== 0 || (int)$eocd['cdDisk'] !== 0) {
            self::$lastError = 'needs_zip'; // أرشيف متعدد الأقراص
            return [];
        }
        // ZIP64: القيم الحقيقية بسجل نهاية فهرس موسع قبل هذا السجل
        if ($entriesTotal === 0xFFFF || $cdSize === 0xFFFFFFFF || $cdOffset === 0xFFFFFFFF) {
            $zip64 = self::parseZip64End($bytes, $eocdPos);
            if ($zip64 === null) {
                return [];
            }
            [$entriesTotal, $cdSize, $cdOffset] = $zip64;
        }
        if ($entriesTotal < 1 || $entriesTotal > 5000 || $cdSize < 0 || $cdOffset < 0) {
            return [];
        }
        // بادئة قبل الأرشيف (نادر) تزحزح كل الإزاحات بنفس المقدار
        $shift = $eocdPos - $cdSize - $cdOffset;
        if ($shift < 0) {
            $shift = 0;
        }
        $pos = $cdOffset + $shift;
        if ($pos + $cdSize > $len) {
            return [];
        }
        $entries = [];
        for ($n = 0; $n < $entriesTotal; $n++) {
            if ($pos + 46 > $len || substr($bytes, $pos, 4) !== "PK\x01\x02") {
                break;
            }
            $cd = unpack(
                'Vsig/vverMade/vverNeed/vflags/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp'
                . '/vnameLen/vextraLen/vcommentLen/vdiskStart/vintAttr/VextAttr/Voffset',
                substr($bytes, $pos, 46)
            );
            if ($cd === false) {
                break;
            }
            $nameLen = (int)$cd['nameLen'];
            $extraLen = (int)$cd['extraLen'];
            $commentLen = (int)$cd['commentLen'];
            if ($pos + 46 + $nameLen + $extraLen + $commentLen > $len) {
                break;
            }
            $name = substr($bytes, $pos + 46, $nameLen);
            $extra = substr($bytes, $pos + 46 + $nameLen, $extraLen);
            $uncomp = (int)$cd['uncomp'];
            $comp = (int)$cd['comp'];
            $offset = (int)$cd['offset'];
            if ($uncomp === 0xFFFFFFFF || $comp === 0xFFFFFFFF || $offset === 0xFFFFFFFF) {
                [$uncomp, $comp, $offset] = self::applyZip64Extra($extra, $uncomp, $comp, $offset);
            }
            if ((int)$cd['diskStart'] === 0 && $name !== '' && !str_ends_with($name, '/')) {
                $entries[str_replace('\\', '/', $name)] = [
                    'flags'  => (int)$cd['flags'],
                    'method' => (int)$cd['method'],
                    'crc'    => (int)$cd['crc'],
                    'comp'   => $comp,
                    'uncomp' => $uncomp,
                    'offset' => $offset + $shift,
                ];
            }
            $pos += 46 + $nameLen + $extraLen + $commentLen;
        }
        return $entries;
    }

    /** @return array{0:int,1:int,2:int}|null [العدد, حجم الفهرس, إزاحته] */
    private static function parseZip64End(string $bytes, int $eocdPos): ?array
    {
        // محدد موقع سجل ZIP64 يسبق نهاية الفهرس العادية مباشرة
        $locPos = $eocdPos - 20;
        if ($locPos < 0 || substr($bytes, $locPos, 4) !== "PK\x06\x07") {
            return null;
        }
        $loc = unpack('Vsig/Vdisk/Poffset/Vdisks', substr($bytes, $locPos, 20));
        if ($loc === false || (int)$loc['disk'] !== 0) {
            return null;
        }
        $pos = (int)$loc['offset'];
        if ($pos < 0 || $pos + 56 > strlen($bytes) || substr($bytes, $pos, 4) !== "PK\x06\x06") {
            return null;
        }
        $rec = unpack(
            'Vsig/Psize/vverMade/vverNeed/Vdisk/VcdDisk/PentriesDisk/Pentries/PcdSize/PcdOffset',
            substr($bytes, $pos, 56)
        );
        if ($rec === false || (int)$rec['disk'] !== 0 || (int)$rec['cdDisk'] !== 0) {
            return null;
        }
        return [(int)$rec['entries'], (int)$rec['cdSize'], (int)$rec['cdOffset']];
    }

    /**
     * قيم ZIP64 من الحقل الإضافي 0x0001، بترتيب: غير مضغوط، مضغوط،
     * إزاحة — ولا تظهر إلا القيم التي كانت 0xFFFFFFFF بالترويسة.
     * @return array{0:int,1:int,2:int}
     */
    private static function applyZip64Extra(string $extra, int $uncomp, int $comp, int $offset): array
    {
        $pos = 0;
        $len = strlen($extra);
        while ($pos + 4 <= $len) {
            $head = unpack('vid/vsize', substr($extra, $pos, 4));
            if ($head === false) {
                break;
            }
            $size = (int)$head['size'];
            $data = substr($extra, $pos + 4, $size);
            if ((int)$head['id'] === 0x0001) {
                $p = 0;
                foreach ([&$uncomp, &$comp, &$offset] as &$val) {
                    if ($val === 0xFFFFFFFF && $p + 8 <= strlen($data)) {
                        $val = (int)unpack('P', substr($data, $p, 8))[1];
                        $p += 8;
                    }
                }
                unset($val);
                break;
            }
            $pos += 4 + $size;
        }
        return [$uncomp, $comp, $offset];
    }

    /**
     * بديل أخير لو الفهرس المركزي تالف: مسح الترويسات المحلية.
     * يشتغل على ملفات بلا واصف بيانات وأحجام معروفة (كملفات كاتبنا).
     * @return array<string,array>
     */
    private static function parseLocalHeaders(string $bytes): array
    {
        $entries = [];
        $len = strlen($bytes);
        $pos = 0;
        while ($pos + 30 <= $len && count($entries) < 5000) {
            $found = strpos($bytes, "PK\x03\x04", $pos);
            if ($found === false || $found + 30 > $len) {
                break;
            }
            $local = unpack(
                'Vsig/vverNeed/vflags/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen',
                substr($bytes, $found, 30)
            );
            if ($local === false) {
                break;
            }
            $nameLen = (int)$local['nameLen'];
            $extraLen = (int)$local['extraLen'];
            $dataStart = $found + 30 + $nameLen + $extraLen;
            if ($dataStart > $len) {
                break;
            }
            $name = substr($bytes, $found + 30, $nameLen);
            $extra = substr($bytes, $found + 30 + $nameLen, $extraLen);
            $uncomp = (int)$local['uncomp'];
            $comp = (int)$local['comp'];
            if ($uncomp === 0xFFFFFFFF || $comp === 0xFFFFFFFF) {
                [$uncomp, $comp] = self::applyZip64Extra($extra, $uncomp, $comp, 0);
            }
            // واصف بيانات أو حجم مجهول: ما نعرف وين ينتهي الجزء
            if (((int)$local['flags'] & 0x8) !== 0 || $dataStart + $comp > $len) {
                break;
            }
            if ($name !== '' && !str_ends_with($name, '/')) {
                $entries[str_replace('\\', '/', $name)] = [
                    'flags'  => (int)$local['flags'],
                    'method' => (int)$local['method'],
                    'crc'    => (int)$local['crc'],
                    'comp'   => $comp,
                    'uncomp' => $uncomp,
                    'offset' => $found,
                ];
            }
            $pos = $dataStart + $comp;
        }
        return $entries;
    }

    /** تطبيع مسار جزء داخل الحزمة (حل . و .. بدون خروج عن الجذر) */
    private static function normalizePackagePath(string $path): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }
        return implode('/', $parts);
    }

    /** قراءة XML من داخل ملف XLSX مع حد حجم وحماية من الكيانات الخارجية */
    private static function xlsxXml(array $pkg, string $name): ?SimpleXMLElement
    {
        $xml = self::packageGet($pkg, $name);
        if ($xml === null || trim($xml) === '') {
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
    private static function xlsxDateStyles(array $pkg): array
    {
        $styles = self::xlsxXml($pkg, 'xl/styles.xml');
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
                if (!isset($shared[(int)$v])) {
                    // مرجع لنص مشترك غير موجود/مقطوع: لا نفرغ الخلية بصمت
                    self::warn('truncated_shared_strings');
                    return '';
                }
                return $shared[(int)$v];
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
