<?php

/**
 * كتالوج مواصفات الأجهزة: بطاقة مواصفات واحدة لكل موديل،
 * تُربط بها الأصول (assets.spec_id) ومجموعات المعامل (lab_device_groups.spec_id).
 * الإنشاء تلقائي، ويوجد ملف SQL اختياري: database/device_specs_catalog.sql
 */
class DeviceSpec
{
    private $db;
    private static bool $schemaChecked = false;

    public const FIELDS = [
        'name', 'brand', 'type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network', 'notes',
    ];

    /** حقول المواصفات القابلة للتجاوز على مستوى الأصل */
    public const SPEC_FIELDS = ['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'];

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureSchema();
    }

    public function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        // فحص المخطط (CREATE/INFORMATION_SCHEMA ×24) بكل طلب ثقيل على
        // الاستضافة المشتركة: بعد نجاحه مرة، تخطاه ساعة داخل الجلسة.
        // الفشل ما ينحفظ نجاحاً، والجلسة الجديدة تعيد الفحص كامل.
        if (session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_devicespec_schema_checked'] ?? 0)) < 3600) {
            self::$schemaChecked = true;
            return;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `device_specs` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(190) NOT NULL,
                `brand` VARCHAR(190) NOT NULL DEFAULT '',
                `type` VARCHAR(190) NOT NULL DEFAULT '',
                `cpu` VARCHAR(190) NOT NULL DEFAULT '',
                `gpu` VARCHAR(190) NOT NULL DEFAULT '',
                `ram` VARCHAR(100) NOT NULL DEFAULT '',
                `storage` VARCHAR(100) NOT NULL DEFAULT '',
                `psu` VARCHAR(100) NOT NULL DEFAULT '',
                `os` VARCHAR(190) NOT NULL DEFAULT '',
                `network` VARCHAR(100) NOT NULL DEFAULT '',
                `notes` TEXT NULL,
                `spec_hash` CHAR(40) NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_device_spec_hash` (`spec_hash`),
                KEY `idx_device_spec_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            // الكاش بس لو كل الأعمدة مؤكدة: جدول هدف ناقص أو فشل
            // فحص ما ينحفظ نجاحاً، فيُعاد الفحص بالطلب التالي.
            $columnsOk = $this->addColumnIfMissing('assets', 'spec_id', 'INT UNSIGNED NULL');
            foreach (self::SPEC_FIELDS as $f) {
                $len = in_array($f, ['ram', 'storage', 'psu', 'network'], true) ? 100 : 190;
                $columnsOk = $this->addColumnIfMissing('assets', $f, "VARCHAR({$len}) NOT NULL DEFAULT ''") && $columnsOk;
            }
            $columnsOk = $this->addColumnIfMissing('lab_device_groups', 'spec_id', 'INT UNSIGNED NULL') && $columnsOk;
            $columnsOk = $this->addColumnIfMissing('classroom_items', 'spec_id', 'INT UNSIGNED NULL') && $columnsOk;
            $columnsOk = $this->addColumnIfMissing('classroom_items', 'spec_unlinked', 'TINYINT(1) NOT NULL DEFAULT 0') && $columnsOk;
            // لا نعلّم الفحص منجزاً إلا بعد نجاحه فعلاً: لو فشل إنشاء
            // الجدول (مثلاً بعد حذف يدوي) تُعاد المحاولة بالطلب التالي
            // بدل أن تفشل كل عمليات الكتالوج بصمت طوال الطلب.
            if (!$this->tableExists('device_specs')) {
                throw new RuntimeException('device_specs table missing after ensureSchema');
            }
            self::$schemaChecked = true;
            if ($columnsOk && session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_devicespec_schema_checked'] = time();
            }
        } catch (Throwable $e) {
            error_log('[DeviceSpec::ensureSchema] ' . $e->getMessage());
        }
    }

    private function tableExists(string $table): bool
    {
        try {
            $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1");
            $this->db->bind(':t', $table);
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        try {
            $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1");
            $this->db->bind(':t', $table);
            $this->db->bind(':c', $column);
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** true بس لو العمود مؤكد موجود (كان موجوداً أو أُضيف تواً) */
    private function addColumnIfMissing(string $table, string $column, string $definition): bool
    {
        // معرفات DDL ما تنربط ب placeholders: قائمة بيضاء للجداول ونمط صارم للعمود والتعريف
        if (!in_array($table, ['assets', 'lab_device_groups', 'classroom_items'], true)
            || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)
            || !preg_match("/^(INT UNSIGNED NULL|TINYINT\\(1\\) NOT NULL DEFAULT 0|VARCHAR\\(\\d+\\) NOT NULL DEFAULT '')$/", $definition)) {
            return false;
        }
        if (!$this->tableExists($table)) {
            return false;
        }
        if ($this->columnExists($table, $column)) {
            return true;
        }
        $this->db->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        $this->db->execute();
        return true;
    }

    /** تنظيف عام: مسافات موحدة وقيم placeholder فارغة */
    private static function cleanSpecValue(string $v): string
    {
        $v = trim(preg_replace('/\s+/u', ' ', trim($v)) ?? '');
        $v = trim($v, " \t\n\r\0\x0B,;|");
        $lower = mb_strtolower($v);
        if (in_array($lower, ['', '-', '/', '\\', '\\\\', '—', '–', 'n/a', 'na', 'none', 'null', 'غير محدد', 'لا يوجد'], true)) {
            return '';
        }
        return $v;
    }

    private static function formatNumber(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    private static function normalizeRam(string $v): string
    {
        $v = self::cleanSpecValue($v);
        if ($v === '') return '';
        $ddr = '';
        if (preg_match('/\b(LPDDR\dX?|DDR\d)\b/i', $v, $m)) {
            $ddr = ' ' . strtoupper($m[1]);
        }
        // 2x8GB / 2×8G تبقى معلومة التركيب كما هي بصيغة موحدة
        if (preg_match('/(\d+)\s*[x×]\s*(\d+(?:\.\d+)?)\s*(GB|G|MB|M)?\b/iu', $v, $m)) {
            $each = (float)$m[2];
            $unit = strtoupper($m[3] ?? 'GB');
            if ($unit === 'M' || $unit === 'MB') $each /= 1024;
            return (int)$m[1] . '×' . self::formatNumber($each) . 'GB' . $ddr;
        }
        if (preg_match('/(\d+(?:\.\d+)?)\s*(GB|G|MB|M)\b/i', $v, $m)
            || preg_match('/^(\d+(?:\.\d+)?)$/', $v, $m)) {
            $n = (float)$m[1];
            $unit = strtoupper($m[2] ?? 'GB');
            if ($unit === 'M' || $unit === 'MB') {
                if ($n >= 1024) {
                    $n /= 1024;
                } else {
                    return self::formatNumber($n) . 'MB' . $ddr;
                }
            }
            return self::formatNumber($n) . 'GB' . $ddr;
        }
        return preg_replace('/\bram\b/i', '', $v) !== null
            ? trim(preg_replace('/\s+/u', ' ', preg_replace('/\bram\b/i', '', $v)))
            : $v;
    }

    private static function normalizeStoragePart(string $v): string
    {
        $v = self::cleanSpecValue($v);
        if ($v === '') return '';
        $type = '';
        if (preg_match('/\bNVME\b/i', $v)) $type = 'NVMe SSD';
        elseif (preg_match('/\bSSHD\b/i', $v)) $type = 'SSHD';
        elseif (preg_match('/\bSSD\b/i', $v)) $type = 'SSD';
        elseif (preg_match('/\bHDD\b/i', $v)) $type = 'HDD';
        elseif (preg_match('/\bEMMC\b/i', $v)) $type = 'eMMC';
        elseif (preg_match('/\bUFS\b/i', $v)) $type = 'UFS';

        $count = '';
        if (preg_match('/^(\d+)\s*[x×]\s*/iu', $v, $m)) {
            $count = (int)$m[1] . '×';
            $v = substr($v, strlen($m[0]));
        }
        $bareWithType = preg_match('/^(\d+(?:\.\d+)?)\s*[- ]\s*(?:NVME|SSD|HDD|SSHD|EMMC|UFS)\b/i', $v, $bm);
        if ($bareWithType
            || preg_match('/(\d+(?:\.\d+)?)\s*(TB|T|GB|G|MB|M)\b/i', $v, $m)
            || preg_match('/^(\d+(?:\.\d+)?)$/', $v, $m)) {
            if ($bareWithType) {
                $m = [null, $bm[1], (float)$bm[1] <= 4 ? 'TB' : 'GB'];
            }
            $n = (float)$m[1];
            $unit = strtoupper($m[2] ?? 'GB');
            $gb = ($unit === 'T' || $unit === 'TB') ? $n * 1024
                : (($unit === 'M' || $unit === 'MB') ? $n / 1024 : $n);
            if ($gb >= 1000) {
                $capacity = self::formatNumber(round($gb / 1024, 2)) . 'TB';
                // 1000GB التسويقية = 1TB، و1024GB = 1TB أيضاً
                if (abs($gb - 1000) < 1 || abs($gb - 1024) < 1) $capacity = '1TB';
                if (abs($gb - 2000) < 1 || abs($gb - 2048) < 1) $capacity = '2TB';
            } elseif ($gb >= 1) {
                $capacity = self::formatNumber($gb) . 'GB';
            } else {
                $capacity = self::formatNumber($gb * 1024) . 'MB';
            }
            return trim($count . $capacity . ($type !== '' ? ' ' . $type : ''));
        }
        return $type !== '' ? $type : $v;
    }

    private static function normalizeStorage(string $v): string
    {
        $v = self::cleanSpecValue($v);
        if ($v === '') return '';
        // أقراص متعددة: 256GB SSD + 1TB HDD
        $parts = preg_split('/\s*\+\s*/u', $v) ?: [$v];
        $out = [];
        foreach ($parts as $part) {
            $n = self::normalizeStoragePart($part);
            if ($n !== '') $out[] = $n;
        }
        return implode(' + ', $out);
    }

    private static function normalizePsu(string $v): string
    {
        $v = self::cleanSpecValue($v);
        if ($v === '') return '';
        if (preg_match('/(\d+(?:\.\d+)?)\s*(KW|W|WATT|WATTS)?\b/i', $v, $m)
            && (isset($m[2]) && $m[2] !== '' || preg_match('/^W\s*\d/i', $v) || preg_match('/^\d+(?:\.\d+)?$/', $v))) {
            $n = (float)$m[1];
            if (isset($m[2]) && strtoupper($m[2]) === 'KW') $n *= 1000;
            return self::formatNumber($n) . 'W';
        }
        if (preg_match('/\bW\s*(\d+(?:\.\d+)?)/i', $v, $m)) {
            return self::formatNumber((float)$m[1]) . 'W';
        }
        return $v;
    }

    private static function normalizeNetwork(string $v): string
    {
        $v = self::cleanSpecValue($v);
        if ($v === '') return '';
        $lower = mb_strtolower($v);
        $hasWifi = (bool)preg_match('/wi[\s\-]?fi|wireless|واي\s*فاي|لاسلكي/u', $lower);
        $hasEthernet = (bool)preg_match('/ethernet|إيثرنت|ايثرنت|(?<!لا)سلكي/u', $lower);
        if ($hasWifi && $hasEthernet) return 'Ethernet + Wi-Fi';
        if ($hasWifi) {
            return preg_match('/wi[\s\-]?fi\s*([0-9]+[a-z]?)/i', $v, $m)
                ? 'Wi-Fi ' . strtoupper($m[1]) : 'Wi-Fi';
        }
        if ($hasEthernet) {
            if (preg_match('/10\s*(?:g|gb|gbe)/i', $lower)) return '10GbE Ethernet';
            if (preg_match('/2\.5\s*(?:g|gb|gbe)/i', $lower)) return '2.5GbE Ethernet';
            if (str_contains($lower, 'gigabit')) return 'Gigabit Ethernet';
            return 'Ethernet';
        }
        if (preg_match('/\bfiber\b|ألياف/u', $lower)) return 'Fiber';
        return $v;
    }

    private static function normalizeOs(string $v): string
    {
        $v = self::cleanSpecValue($v);
        if ($v === '') return '';
        if (preg_match('/\b(?:windows|win)\s*(server\s*)?(\d{1,4})?\s*(pro|professional|enterprise|home|education|ultimate|starter)?\b/i', $v, $m)) {
            $out = 'Windows';
            if (!empty($m[1])) $out .= ' Server';
            if (!empty($m[2])) $out .= ' ' . $m[2];
            if (!empty($m[3])) {
                $edition = strtolower($m[3]);
                $out .= ' ' . ($edition === 'professional' ? 'Pro' : ucfirst($edition));
            }
            return $out;
        }
        $known = [
            '/\bubuntu\b/i' => 'Ubuntu', '/\bdebian\b/i' => 'Debian',
            '/\bfedora\b/i' => 'Fedora', '/\bmacos\b/i' => 'macOS',
            '/\bchrome\s*os\b/i' => 'ChromeOS', '/\blinux\b/i' => 'Linux',
        ];
        foreach ($known as $pattern => $label) {
            if (preg_match($pattern, $v)) {
                $rest = trim(preg_replace($pattern, '', $v) ?? '');
                $rest = trim(preg_replace('/\blts\b/i', 'LTS', $rest) ?? '');
                return trim($label . ($rest !== '' ? ' ' . $rest : ''));
            }
        }
        return $v;
    }

    /** توحيد أسماء العلامات فقط، دون لمس أرقام الموديلات */
    private static function normalizeChip(string $v): string
    {
        $v = self::cleanSpecValue($v);
        if ($v === '') return '';
        $map = [
            'intel' => 'Intel', 'nvidia' => 'NVIDIA', 'amd' => 'AMD',
            'geforce' => 'GeForce', 'radeon' => 'Radeon', 'graphics' => 'Graphics',
            'uhd' => 'UHD', 'iris' => 'Iris', 'xeon' => 'Xeon', 'ryzen' => 'Ryzen',
            'pentium' => 'Pentium', 'celeron' => 'Celeron', 'athlon' => 'Athlon',
            'threadripper' => 'Threadripper', 'core' => 'Core', 'quadro' => 'Quadro',
            'rtx' => 'RTX', 'gtx' => 'GTX', 'gt' => 'GT', 'rx' => 'RX',
            'apple' => 'Apple', 'qualcomm' => 'Qualcomm', 'snapdragon' => 'Snapdragon',
        ];
        foreach ($map as $from => $to) {
            $v = preg_replace('/\b' . preg_quote($from, '/') . '\b/i', $to, $v) ?? $v;
        }
        // HD مستقلة فقط حتى لا تتأثر كلمات أخرى
        $v = preg_replace('/\bhd\b/i', 'HD', $v) ?? $v;
        $v = preg_replace('/\bxe\b/i', 'Xe', $v) ?? $v;
        // Intel Core i7 3770 -> Intel Core i7-3770
        $v = preg_replace('/\b(i[3579])\s+(\d{4,5}[A-Z]?)\b/i', '$1-$2', $v) ?? $v;
        $v = preg_replace('/\b(i[3579])-/i', '$1-', $v) ?? $v;
        return trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
    }

    private static function normalizeBrand(string $v): string
    {
        $v = self::cleanSpecValue($v);
        $known = [
            'hp' => 'HP', 'hewlett-packard' => 'HP', 'dell' => 'Dell',
            'lenovo' => 'Lenovo', 'fujitsu' => 'Fujitsu', 'acer' => 'Acer',
            'asus' => 'ASUS', 'msi' => 'MSI', 'apple' => 'Apple',
            'samsung' => 'Samsung', 'toshiba' => 'Toshiba', 'dynabook' => 'Dynabook',
            'microsoft' => 'Microsoft', 'lg' => 'LG', 'huawei' => 'Huawei',
            'gigabyte' => 'Gigabyte', 'intel' => 'Intel', 'amd' => 'AMD',
        ];
        return $known[mb_strtolower($v)] ?? $v;
    }

    /** تطبيع حقل مواصفة واحد — نقطة التوحيد المركزية لكل المصادر */
    public static function normalizeField(string $field, $value): string
    {
        $v = self::cleanSpecValue((string)($value ?? ''));
        if ($v === '') return '';
        return match ($field) {
            'ram' => self::normalizeRam($v),
            'storage' => self::normalizeStorage($v),
            'psu' => self::normalizePsu($v),
            'network' => self::normalizeNetwork($v),
            'os', 'windows' => self::normalizeOs($v),
            'cpu', 'gpu' => self::normalizeChip($v),
            'brand' => self::normalizeBrand($v),
            default => $v,
        };
    }

    /** تطبيع حقول المواصفات في أي مصفوفة (أصل/مجموعة/استيراد) مع الحفاظ على بقية الحقول */
    public static function normalizeSpecFields(array $d): array
    {
        foreach (array_merge(self::SPEC_FIELDS, ['windows', 'brand']) as $f) {
            if (array_key_exists($f, $d) && $d[$f] !== null) {
                $d[$f] = self::normalizeField($f, $d[$f]);
            }
        }
        return $d;
    }

    /** تطبيع بيانات البطاقة من أي مصدر (أصل/مجموعة معمل/استيراد) */
    public static function normalize(array $d): array
    {
        $name = self::cleanSpecValue((string)($d['name'] ?? ''));
        if ($name === '') {
            $name = self::cleanSpecValue((string)($d['model'] ?? ($d['device_type'] ?? '')));
        }
        $brand = self::normalizeBrand((string)($d['brand'] ?? ''));
        if ($name === '' && $brand !== '') {
            $name = $brand;
        }
        $out = [
            'name'  => mb_substr($name, 0, 190),
            'brand' => mb_substr($brand, 0, 190),
            'type'  => mb_substr(self::cleanSpecValue((string)($d['type'] ?? '')), 0, 190),
        ];
        foreach (self::SPEC_FIELDS as $f) {
            $len = in_array($f, ['ram', 'storage', 'psu', 'network'], true) ? 100 : 190;
            $out[$f] = mb_substr(self::normalizeField($f, $d[$f] ?? ''), 0, $len);
        }
        $notes = trim((string)($d['notes'] ?? ''));
        $out['notes'] = $notes !== '' ? $notes : null;
        return $out;
    }

    public static function hashFor(array $d): string
    {
        $n = self::normalize($d);
        $parts = [];
        foreach (['name', 'brand', 'type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $f) {
            $parts[] = mb_strtolower(trim((string)$n[$f]));
        }
        return sha1(implode('|', $parts));
    }


    /** الرقم التسلسلي بصيغة موحدة للمقارنة (حروف وأرقام فقط) */
    public static function normalizeSerial(string $serial): string
    {
        $serial = mb_strtoupper(trim($serial));
        return preg_replace('/[^A-Z0-9]/u', '', $serial) ?? '';
    }

    /** هل الرقم التسلسلي حقيقي؟ أرقام مثل 0000 أو NONE ما تنحسب تكراراً */
    public static function isRealSerial(string $norm): bool
    {
        if (mb_strlen($norm) < 4) return false;
        $placeholders = [
            'NONE', 'NA', 'NULL', 'UNKNOWN', 'TBD', 'NIL', 'NO',
            'NOTAVAILABLE', 'NOTAPPLICABLE', 'MISSING', 'TEST', 'DEFAULT',
            'SERIAL', 'NOSERIAL', 'WITHOUTSERIAL', 'TOBEFILLEDBYOEM', 'OEM',
            'EMPTY', '1234', '12345', '123456', '1234567', '12345678',
            '0123456789',
        ];
        if (in_array($norm, $placeholders, true)) return false;
        if (preg_match('/^(.)\1+$/u', $norm)) return false;
        return true;
    }

    /**
     * النسخ الزائدة المكررة: نفس الرقم التسلسلي الحقيقي + نفس نوع الجهاز.
     * النسخة الأولى تبقى (الأصل الفردي أولاً ثم الأصغر رقماً)، وكل
     * نسخة بعدها مكررة ما تنحسب مرة ثانية. عنصر قاعة كميته صفر ما
     * يمثل جهازاً فما يدخل الحساب.
     * كل عنصر: kind, spec_id, serial, asset_id, item_id, quantity (+ أي حقول إضافية تمر كما هي)
     */
    public static function duplicateExtras(array $occurrences): array
    {
        $groups = [];
        foreach ($occurrences as $occ) {
            if (($occ['kind'] ?? '') === 'classroom' && (int)($occ['quantity'] ?? 0) <= 0) continue;
            $norm = self::normalizeSerial((string)($occ['serial'] ?? ''));
            if (!self::isRealSerial($norm)) continue;
            $occ['serial_norm'] = $norm;
            $groups[(string)($occ['group_key'] ?? (int)($occ['spec_id'] ?? 0)) . '|' . $norm][] = $occ;
        }
        $extras = [];
        $duplicates = [];
        foreach ($groups as $group) {
            if (count($group) < 2) continue;
            usort($group, function ($a, $b) {
                $kindOrder = (($a['kind'] === 'asset' ? 0 : 1) <=> ($b['kind'] === 'asset' ? 0 : 1));
                if ($kindOrder !== 0) return $kindOrder;
                $aId = (int)(($a['asset_id'] ?? 0) ?: ($a['item_id'] ?? 0));
                $bId = (int)(($b['asset_id'] ?? 0) ?: ($b['item_id'] ?? 0));
                return $aId <=> $bId;
            });
            $duplicates[] = [
                'serial' => $group[0]['serial'],
                'spec_id' => (int)($group[0]['spec_id'] ?? 0),
                'sources' => $group,
                'extra' => count($group) - 1,
            ];
            foreach (array_slice($group, 1) as $extra) $extras[] = $extra;
        }
        return ['extras' => $extras, 'duplicates' => $duplicates];
    }

    /** عدد أنواع الأجهزة في الكتالوج (لبطاقة «أنواع الأجهزة») */
    public function countAll(): int
    {
        if (!$this->tableExists('device_specs')) {
            return 0;
        }
        $this->db->query("SELECT COUNT(*) AS c FROM device_specs");
        $row = $this->db->single();
        return (int)($row->c ?? 0);
    }

    public function getAll(string $q = ''): array
    {
        $hasAssets = $this->tableExists('assets');
        $hasGroups = $this->tableExists('lab_device_groups');
        $assetsCount = $hasAssets
            ? "(SELECT COUNT(*) FROM assets a WHERE a.spec_id = ds.id)"
            : "0";
        $groupsCount = $hasGroups
            ? "(SELECT COUNT(*) FROM lab_device_groups g WHERE g.spec_id = ds.id)"
            : "0";
        $devicesCount = $hasGroups
            ? "(SELECT COALESCE(SUM(g.device_count),0) FROM lab_device_groups g WHERE g.spec_id = ds.id)"
            : "0";
        $labsCount = ($hasGroups && $this->tableExists('labs'))
            ? "(SELECT COUNT(DISTINCT g.lab_id) FROM lab_device_groups g WHERE g.spec_id = ds.id)"
            : "0";
        // ملاحظة: تفاصيل المعامل/المقرات لا تُجلب باستعلام فرعي فيه
        // جدول مشتق مرتبط بالبطاقة (FROM (SELECT ... WHERE g.spec_id = ds.id))
        // لأن MySQL/MariaDB يرفض ارتباط الجدول المشتق بالاستعلام الخارجي
        // بدون LATERAL، فيفشل الاستعلام كله وتظهر العدّادات صفراً.
        // بدلاً من ذلك: عدّادات بسيطة هنا، والتفاصيل باستعلام ثانٍ يُدمج بالأسفل.
        $sql = "SELECT ds.*,
                       {$assetsCount} AS assets_count,
                       {$groupsCount} AS groups_count,
                       {$devicesCount} AS devices_count,
                       {$labsCount} AS labs_count,
                       '' AS usage_labs,
                       '' AS usage_classrooms,
                       '' AS usage_places,
                       0 AS classrooms_count,
                       0 AS classroom_devices,
                       0 AS places_count,
                       0 AS place_devices,
                       0 AS duplicate_deduct,
                       '' AS duplicate_asset_ids,
                       '' AS campuses
                FROM device_specs ds";
        $q = trim($q);
        if ($q !== '') {
            $sql .= " WHERE ds.name LIKE :q OR ds.brand LIKE :q OR ds.type LIKE :q
                      OR ds.cpu LIKE :q OR ds.gpu LIKE :q";
        }
        $sql .= " ORDER BY ds.name ASC, ds.id ASC";
        try {
            $this->db->query($sql);
            if ($q !== '') {
                $this->db->bind(':q', Database::likeContains($q));
            }
            $rows = $this->db->resultSet() ?: [];
            // تفاصيل الاستخدام: مقر||معمل||عدد (مفصولة بـ ;;) لمودال
            // التفاصيل، والمقرات (مفصولة بـ ||) لفلتر المقر — باستعلام
            // واحد مجمّع يُدمج على البطاقات في PHP.
            if ($rows && $hasGroups && $this->tableExists('labs')) {
                try {
                    $this->db->query(
                        "SELECT g.spec_id AS spec_id, l.id AS lab_id, l.campus AS campus, l.name AS lab_name,
                                COALESCE(SUM(g.device_count),0) AS devices
                         FROM lab_device_groups g
                         JOIN labs l ON l.id = g.lab_id
                         WHERE g.spec_id IS NOT NULL AND g.spec_id <> 0
                         GROUP BY g.spec_id, l.id, l.campus, l.name
                         ORDER BY l.campus ASC, l.name ASC"
                    );
                    $usageBySpec = [];
                    $campusesBySpec = [];
                    foreach ($this->db->resultSet() ?: [] as $u) {
                        $sid = (int)$u->spec_id;
                        $usageBySpec[$sid][] = (string)$u->campus . '||' . (string)$u->lab_name
                            . '||' . (int)$u->devices . '||' . (int)($u->lab_id ?? 0);
                        $campus = trim((string)$u->campus);
                        if ($campus !== '') {
                            $campusesBySpec[$sid][$campus] = true;
                        }
                    }
                    foreach ($rows as $row) {
                        $sid = (int)$row->id;
                        $row->usage_labs = isset($usageBySpec[$sid])
                            ? implode(';;', $usageBySpec[$sid]) : '';
                        $row->campuses = isset($campusesBySpec[$sid])
                            ? implode('||', array_keys($campusesBySpec[$sid])) : '';
                    }
                } catch (Throwable $e) {
                    // فشل التفاصيل لا يصفّر العدّادات الأساسية
                    error_log('[DeviceSpec::getAll usage] ' . $e->getMessage());
                }
            }
            // استخدام القاعات: الربط الصريح classroom_items.spec_id هو الأساس.
            // للعناصر القديمة غير المرتبطة لا نطابق إلا اسماً تاماً بعد
            // التطبيع ويشير لنوع واحد فقط، فلا يُعدّ العنصر بأكثر من نوع.
            // والمطابقة التامة الفريدة تُحفظ spec_id (backfill) مرة واحدة.
            if ($rows && $this->tableExists('classroom_items') && $this->tableExists('classrooms')) {
                try {
                    $hasSpecId = $this->columnExists('classroom_items', 'spec_id');
                    $hasSpecUnlinked = $this->columnExists('classroom_items', 'spec_unlinked');
                    $normName = static function ($v): string {
                        $v = mb_strtolower(trim((string)$v));
                        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
                        return trim($v, " \t\n\r\0\x0B-_/.,;|");
                    };
                    $this->db->query("SELECT id, name FROM device_specs");
                    $specIds = [];
                    $idsByName = [];
                    foreach ($this->db->resultSet() ?: [] as $sp) {
                        $specIds[(int)$sp->id] = true;
                        $key = $normName($sp->name ?? '');
                        if ($key !== '') $idsByName[$key][] = (int)$sp->id;
                    }
                    $hasPlaceType = $this->columnExists('classrooms', 'place_type');
                    $placeTypeSelect = $hasPlaceType ? 'c.place_type AS place_type,' : "'classroom' AS place_type,";
                    $specSelect = $hasSpecId ? 'ci.spec_id AS spec_id,' : 'NULL AS spec_id,';
                    $unlinkedSelect = $hasSpecUnlinked ? 'ci.spec_unlinked AS spec_unlinked,' : '0 AS spec_unlinked,';
                    $this->db->query(
                        "SELECT ci.id AS item_id, {$specSelect} {$unlinkedSelect} ci.brand_model AS brand_model,
                                {$placeTypeSelect}
                                c.id AS classroom_id, c.campus AS campus,
                                c.name AS room_name, ci.quantity AS quantity
                         FROM classroom_items ci
                         JOIN classrooms c ON c.id = ci.classroom_id
                         ORDER BY c.campus ASC, c.name ASC, ci.id ASC"
                    );
                    $items = $this->db->resultSet() ?: [];
                    $roomsBySpec = [];
                    $placesBySpec = [];
                    foreach ($items as $item) {
                        // فك الربط الصريح يثبت: لا عدّ ولا مطابقة تلقائية
                        if (!empty($item->spec_unlinked)) {
                            continue;
                        }
                        $sid = (int)($item->spec_id ?? 0);
                        if ($sid <= 0 || !isset($specIds[$sid])) {
                            $sid = 0;
                            $key = $normName($item->brand_model ?? '');
                            $candidates = $key !== '' ? ($idsByName[$key] ?? []) : [];
                            if (count($candidates) === 1) {
                                $sid = (int)$candidates[0];
                                if ($hasSpecId) {
                                    try {
                                        $unlinkedGuard = $hasSpecUnlinked
                                            ? ' AND (spec_unlinked IS NULL OR spec_unlinked = 0)' : '';
                                        $this->db->query("UPDATE classroom_items SET spec_id = :sid
                                                          WHERE id = :id AND (spec_id IS NULL OR spec_id = 0){$unlinkedGuard}");
                                        $this->db->bind(':sid', $sid);
                                        $this->db->bind(':id', (int)$item->item_id);
                                        $this->db->execute();
                                    } catch (Throwable $e) {
                                        error_log('[DeviceSpec::getAll classroom backfill] ' . $e->getMessage());
                                    }
                                }
                            }
                        }
                        if ($sid <= 0) continue;
                        $roomId = (int)$item->classroom_id;
                        $isPlace = in_array((string)($item->place_type ?? 'classroom'),
                            ['warehouse', 'office'], true);
                        $bucket = $isPlace ? 'placesBySpec' : 'roomsBySpec';
                        if (!isset(${$bucket}[$sid][$roomId])) {
                            ${$bucket}[$sid][$roomId] = (object)[
                                'campus' => (string)$item->campus,
                                'room_name' => (string)$item->room_name,
                                'classroom_id' => $roomId,
                                'place_type' => (string)($item->place_type ?? 'classroom'),
                                'devices' => 0,
                            ];
                        }
                        ${$bucket}[$sid][$roomId]->devices += max(0, (int)$item->quantity);
                    }
                    foreach ($rows as $row) {
                        $list = array_values($roomsBySpec[(int)$row->id] ?? []);
                        $row->classrooms_count = count($list);
                        $row->classroom_devices = array_sum(array_map(fn($u) => (int)$u->devices, $list));
                        $row->usage_classrooms = implode(';;', array_map(
                            fn($u) => (string)$u->campus . '||' . (string)$u->room_name
                                . '||' . (int)$u->devices . '||' . (int)$u->classroom_id,
                            $list
                        ));
                        $placeList = array_values($placesBySpec[(int)$row->id] ?? []);
                        $row->places_count = count($placeList);
                        $row->place_devices = array_sum(array_map(fn($u) => (int)$u->devices, $placeList));
                        $row->usage_places = implode(';;', array_map(
                            fn($u) => (string)$u->campus . '||' . (string)$u->room_name
                                . '||' . (int)$u->devices . '||' . (int)$u->classroom_id,
                            $placeList
                        ));
                        // مقر القاعة/المكان يدخل فلتر المقر مثل مقر المعمل
                        $campuses = array_filter(array_map('trim', explode('||', (string)($row->campuses ?? ''))));
                        foreach (array_merge($list, $placeList) as $u) {
                            $campus = trim((string)$u->campus);
                            if ($campus !== '' && !in_array($campus, $campuses, true)) $campuses[] = $campus;
                        }
                        $row->campuses = implode('||', $campuses);
                    }
                } catch (Throwable $e) {
                    error_log('[DeviceSpec::getAll classrooms] ' . $e->getMessage());
                }
            }
            // خصم التكرار المؤكد حتى يكون مجموع كل نوع واحداً بكل الصفحات:
            // نفس الرقم التسلسلي الحقيقي ونفس النوع بأصل وعنصر قاعة
            // (أو أصلين) ينحسب مرة وحدة، والنسخة الزائدة تنخصم من
            // عدّاد مصدرها. duplicate_deduct يبقى للتنبيه البسيط.
            if ($rows) {
                try {
                    $occurrences = [];
                    if ($hasAssets && $this->columnExists('assets', 'spec_id')) {
                        $this->db->query(
                            "SELECT id, spec_id, serial_no FROM assets
                             WHERE spec_id IS NOT NULL AND spec_id <> 0"
                        );
                        foreach ($this->db->resultSet() ?: [] as $a) {
                            $occurrences[] = [
                                'kind' => 'asset', 'spec_id' => (int)$a->spec_id,
                                'serial' => trim((string)($a->serial_no ?? '')),
                                'asset_id' => (int)$a->id, 'item_id' => 0, 'quantity' => 1,
                            ];
                        }
                    }
                    if ($this->tableExists('classroom_items')
                        && $this->columnExists('classroom_items', 'spec_id')) {
                        $unlinkedCond = $this->columnExists('classroom_items', 'spec_unlinked')
                            ? ' AND (spec_unlinked IS NULL OR spec_unlinked = 0)' : '';
                        $ptSelect = $this->columnExists('classrooms', 'place_type')
                            ? 'c.place_type AS place_type' : "'classroom' AS place_type";
                        $this->db->query(
                            "SELECT ci.id, ci.classroom_id, ci.spec_id, ci.serial, ci.quantity, {$ptSelect}
                             FROM classroom_items ci
                             LEFT JOIN classrooms c ON c.id = ci.classroom_id
                             WHERE ci.spec_id IS NOT NULL AND ci.spec_id <> 0{$unlinkedCond}"
                        );
                        foreach ($this->db->resultSet() ?: [] as $ci) {
                            $occurrences[] = [
                                'kind' => in_array((string)($ci->place_type ?? ''), ['warehouse', 'office'], true)
                                    ? 'place' : 'classroom',
                                'spec_id' => (int)$ci->spec_id,
                                'serial' => trim((string)($ci->serial ?? '')),
                                'asset_id' => 0, 'item_id' => (int)$ci->id,
                                'classroom_id' => (int)$ci->classroom_id,
                                'quantity' => max(0, (int)$ci->quantity),
                            ];
                        }
                    }
                    $dedup = self::duplicateExtras($occurrences);
                    $rowById = [];
                    foreach ($rows as $row) {
                        $row->duplicate_deduct = 0;
                        $row->duplicate_asset_ids = '';
                        $rowById[(int)$row->id] = $row;
                    }
                    foreach ($dedup['extras'] as $extra) {
                        $row = $rowById[(int)$extra['spec_id']] ?? null;
                        if ($row === null) continue;
                        $row->duplicate_deduct++;
                        if ($extra['kind'] === 'asset') {
                            $row->assets_count = max(0, (int)$row->assets_count - 1);
                            $ids = array_filter(explode(',', (string)$row->duplicate_asset_ids));
                            $ids[] = (string)(int)$extra['asset_id'];
                            $row->duplicate_asset_ids = implode(',', $ids);
                        } else {
                            $isPlaceExtra = ($extra['kind'] ?? '') === 'place';
                            if ($isPlaceExtra) {
                                $row->place_devices = max(0, (int)($row->place_devices ?? 0) - 1);
                            } else {
                                $row->classroom_devices = max(0, (int)$row->classroom_devices - 1);
                            }
                            // عدد أجهزة المكان بتفاصيل الاستخدام ينقص بنفس القدر
                            $usageField = $isPlaceExtra ? 'usage_places' : 'usage_classrooms';
                            $parts = [];
                            foreach (explode(';;', (string)($row->$usageField ?? '')) as $part) {
                                if ($part === '') continue;
                                $bits = explode('||', $part);
                                if ((int)($bits[3] ?? 0) === (int)($extra['classroom_id'] ?? 0)) {
                                    $bits[2] = (string)max(0, (int)($bits[2] ?? 0) - 1);
                                }
                                $parts[] = implode('||', $bits);
                            }
                            $row->$usageField = implode(';;', $parts);
                        }
                    }
                } catch (Throwable $e) {
                    error_log('[DeviceSpec::getAll duplicates] ' . $e->getMessage());
                }
            }
            return $rows;
        } catch (Throwable $e) {
            error_log('[DeviceSpec::getAll] ' . $e->getMessage());
            // احتياط: لو فشل استعلام العدّادات الفرعي لأي سبب، اعرض
            // البطاقات نفسها بعدّادات صفر بدل إظهار الكتالوج فارغاً.
            try {
                $sql = "SELECT ds.*, 0 AS assets_count, 0 AS groups_count,
                               0 AS devices_count, 0 AS labs_count,
                               '' AS usage_labs, '' AS usage_classrooms,
                               0 AS classrooms_count, 0 AS classroom_devices,
                               0 AS duplicate_deduct,
                               '' AS duplicate_asset_ids,
                               '' AS campuses
                        FROM device_specs ds";
                if ($q !== '') {
                    $sql .= " WHERE ds.name LIKE :q OR ds.brand LIKE :q OR ds.type LIKE :q
                              OR ds.cpu LIKE :q OR ds.gpu LIKE :q";
                }
                $sql .= " ORDER BY ds.name ASC, ds.id ASC";
                $this->db->query($sql);
                if ($q !== '') {
                    $this->db->bind(':q', Database::likeContains($q));
                }
                return $this->db->resultSet() ?: [];
            } catch (Throwable $e2) {
                error_log('[DeviceSpec::getAll fallback] ' . $e2->getMessage());
                return [];
            }
        }
    }

    /**
     * صفوف خريطة التوزيع الخام لكل الأنواع (أو نوع واحد عند تمرير معرفه):
     * مجموعات المعامل مجمعة لكل معمل، وعناصر القاعات صفاً صفاً، والأصول
     * الفردية مع موقعها وعهدتها وقيم تجاوز المواصفات، وشجرة المواقع
     * لاستنتاج مقر الأصل من جذر موقعه. الربط كله عبر spec_id فقط حتى
     * تطابق الإجماليات عدّادات الاستخدام في getAll() (يُستدعى قبلها
     * عادةً فيحفظ ربط عناصر القاعات القديمة المطابقة تماماً).
     * نطاق المواقع لا يُطبق هنا: الكنترولر يقيّد التفاصيل المعروضة
     * ويبقي الإجماليات كما هي مع سطر «خارج نطاقك» للمطابقة.
     *
     * @return array{labs:array,classrooms:array,assets:array,locations:array}
     */
    public function distributionRows(?int $specId = null): array
    {
        $out = ['labs' => [], 'classrooms' => [], 'assets' => [], 'locations' => []];
        $specId = ($specId !== null && $specId > 0) ? $specId : null;

        if ($this->tableExists('lab_device_groups') && $this->tableExists('labs')
            && $this->columnExists('lab_device_groups', 'spec_id')) {
            try {
                $cond = $specId !== null ? 'g.spec_id = :dist_spec_id'
                    : 'g.spec_id IS NOT NULL AND g.spec_id <> 0';
                $this->db->query(
                    "SELECT g.spec_id AS spec_id, l.id AS lab_id, l.name AS lab_name,
                            TRIM(l.campus) AS campus, l.location_id AS location_id,
                            COUNT(*) AS groups_count,
                            COALESCE(SUM(g.device_count),0) AS devices
                     FROM lab_device_groups g
                     JOIN labs l ON l.id = g.lab_id
                     WHERE {$cond}
                     GROUP BY g.spec_id, l.id, l.name, l.campus, l.location_id
                     ORDER BY l.campus ASC, l.name ASC"
                );
                if ($specId !== null) $this->db->bind(':dist_spec_id', $specId);
                $out['labs'] = $this->db->resultSet() ?: [];
            } catch (Throwable $e) {
                error_log('[DeviceSpec::distributionRows labs] ' . $e->getMessage());
            }
        }

        if ($this->tableExists('classroom_items') && $this->tableExists('classrooms')
            && $this->columnExists('classroom_items', 'spec_id')) {
            try {
                $hasBuilding = $this->columnExists('classrooms', 'building');
                $ptSelect = $this->columnExists('classrooms', 'place_type')
                    ? 'c.place_type AS place_type,' : "'classroom' AS place_type,";
                $hasUnlinked = $this->columnExists('classroom_items', 'spec_unlinked');
                $buildingSelect = $hasBuilding ? 'c.building AS building,' : "'' AS building,";
                $cond = $specId !== null ? 'ci.spec_id = :dist_spec_id'
                    : 'ci.spec_id IS NOT NULL AND ci.spec_id <> 0';
                if ($hasUnlinked) {
                    $cond .= ' AND (ci.spec_unlinked IS NULL OR ci.spec_unlinked = 0)';
                }
                $this->db->query(
                    "SELECT ci.spec_id AS spec_id, ci.id AS item_id, {$ptSelect}
                            c.id AS classroom_id, c.name AS room_name,
                            TRIM(c.campus) AS campus, {$buildingSelect}
                            c.location_id AS location_id,
                            ci.item_type AS item_type, ci.brand_model AS brand_model,
                            ci.serial AS serial, ci.status AS status,
                            ci.quantity AS quantity
                     FROM classroom_items ci
                     JOIN classrooms c ON c.id = ci.classroom_id
                     WHERE {$cond}
                     ORDER BY c.campus ASC, c.name ASC, ci.id ASC"
                );
                if ($specId !== null) $this->db->bind(':dist_spec_id', $specId);
                $out['classrooms'] = $this->db->resultSet() ?: [];
            } catch (Throwable $e) {
                error_log('[DeviceSpec::distributionRows classrooms] ' . $e->getMessage());
            }
        }

        if ($this->tableExists('assets') && $this->columnExists('assets', 'spec_id')) {
            $overrideCols = [];
            foreach (self::SPEC_FIELDS as $f) {
                $overrideCols[] = $this->columnExists('assets', $f)
                    ? "a.{$f} AS {$f}" : "'' AS {$f}";
            }
            $cond = $specId !== null ? 'a.spec_id = :dist_spec_id'
                : 'a.spec_id IS NOT NULL AND a.spec_id <> 0';
            // أصل خارج الخدمة/مكهن لا يدخل رصيد عهدة ولا توزيعاً
            if ($this->columnExists('assets', 'status')) {
                $cond .= " AND LOWER(COALESCE(a.status, '')) NOT IN"
                    . " ('retired', 'مكهن', 'disposed', 'مستبعد')";
            }
            $hasLocations = $this->tableExists('locations');
            $hasUsers = $this->tableExists('users');
            $locSelect = $hasLocations ? 'loc.name_ar AS location_name,' : "'' AS location_name,";
            $locJoin = $hasLocations ? 'LEFT JOIN locations loc ON loc.id = a.location_id' : '';
            $userSelect = $hasUsers ? 'u.name AS assigned_name' : "'' AS assigned_name";
            $userJoin = $hasUsers ? 'LEFT JOIN users u ON u.id = a.assigned_to' : '';
            try {
                $this->db->query(
                    "SELECT a.id AS id, a.spec_id AS spec_id, a.asset_tag AS asset_tag,
                            a.serial_no AS serial_no, a.status AS status,
                            a.location_id AS location_id, a.assigned_to AS assigned_to,
                            {$locSelect} {$userSelect},
                            " . implode(', ', $overrideCols) . "
                     FROM assets a {$locJoin} {$userJoin}
                     WHERE {$cond}
                     ORDER BY a.id ASC"
                );
                if ($specId !== null) $this->db->bind(':dist_spec_id', $specId);
                $out['assets'] = $this->db->resultSet() ?: [];
            } catch (Throwable $e) {
                error_log('[DeviceSpec::distributionRows assets] ' . $e->getMessage());
            }
        }

        if ($this->tableExists('locations')) {
            try {
                $this->db->query("SELECT id, parent_id, name_ar, type FROM locations");
                $out['locations'] = $this->db->resultSet() ?: [];
            } catch (Throwable $e) {
                error_log('[DeviceSpec::distributionRows locations] ' . $e->getMessage());
            }
        }

        return $out;
    }

    /**
     * ما لا يدخل رصيد «رصد العهد العينية» لأنه بلا نوع مرتبط:
     * شاشات المعامل بعدّاد monitor_count المستقل، وبنود قاعات/أماكن
     * بلا spec_id صالح أو مفكوكة عمداً (spec_unlinked)، ومجموعات
     * معامل بلا نوع. تُعرض أسفل الصفحة بعددها حتى لا ينقص الرصيد
     * بصمت. النطاق والفلاتر بالكنترولر مثل بقية التفاصيل.
     *
     * @return array{monitors:array,unlinked_items:array,unlinked_groups:array}
     */
    public function rasdExtras(): array
    {
        $out = ['monitors' => [], 'unlinked_items' => [], 'unlinked_groups' => []];

        if ($this->tableExists('lab_device_groups') && $this->tableExists('labs')) {
            $hasMonitorCount = $this->columnExists('lab_device_groups', 'monitor_count');
            $hasMonitorType = $this->columnExists('lab_device_groups', 'monitor_type');
            $hasSpecId = $this->columnExists('lab_device_groups', 'spec_id');
            if ($hasMonitorCount) {
                try {
                    $typeSelect = $hasMonitorType ? 'g.monitor_type AS monitor_type,' : "'' AS monitor_type,";
                    $this->db->query(
                        "SELECT l.id AS lab_id, l.name AS lab_name, TRIM(l.campus) AS campus,
                                l.location_id AS location_id, {$typeSelect}
                                COALESCE(SUM(g.monitor_count),0) AS monitors
                         FROM lab_device_groups g
                         JOIN labs l ON l.id = g.lab_id
                         WHERE g.monitor_count > 0
                         GROUP BY l.id, l.name, l.campus, l.location_id"
                        . ($hasMonitorType ? ', g.monitor_type' : '')
                        . " ORDER BY l.campus ASC, l.name ASC"
                    );
                    $out['monitors'] = $this->db->resultSet() ?: [];
                } catch (Throwable $e) {
                    error_log('[DeviceSpec::rasdExtras monitors] ' . $e->getMessage());
                }
            }
            if ($hasSpecId) {
                try {
                    $this->db->query(
                        "SELECT g.id AS group_id, g.device_type AS device_type,
                                g.device_count AS device_count,
                                l.id AS lab_id, l.name AS lab_name, TRIM(l.campus) AS campus,
                                l.location_id AS location_id
                         FROM lab_device_groups g
                         JOIN labs l ON l.id = g.lab_id
                         LEFT JOIN device_specs ds ON ds.id = g.spec_id
                         WHERE g.device_count > 0
                           AND (g.spec_id IS NULL OR g.spec_id = 0 OR ds.id IS NULL)
                         ORDER BY l.campus ASC, l.name ASC, g.id ASC"
                    );
                    $out['unlinked_groups'] = $this->db->resultSet() ?: [];
                } catch (Throwable $e) {
                    error_log('[DeviceSpec::rasdExtras groups] ' . $e->getMessage());
                }
            }
        }

        if ($this->tableExists('classroom_items') && $this->tableExists('classrooms')) {
            try {
                $hasSpecId = $this->columnExists('classroom_items', 'spec_id');
                $hasUnlinked = $this->columnExists('classroom_items', 'spec_unlinked');
                $hasBuilding = $this->columnExists('classrooms', 'building');
                $ptSelect = $this->columnExists('classrooms', 'place_type')
                    ? 'c.place_type AS place_type,' : "'classroom' AS place_type,";
                $buildingSelect = $hasBuilding ? 'c.building AS building,' : "'' AS building,";
                $unlinkedSelect = $hasUnlinked ? 'ci.spec_unlinked AS spec_unlinked,' : '0 AS spec_unlinked,';
                if (!$hasSpecId) {
                    $cond = '1 = 1';
                    $join = '';
                } else {
                    $join = 'LEFT JOIN device_specs ds ON ds.id = ci.spec_id';
                    $cond = '(ci.spec_id IS NULL OR ci.spec_id = 0 OR ds.id IS NULL'
                        . ($hasUnlinked ? ' OR ci.spec_unlinked = 1' : '') . ')';
                }
                $this->db->query(
                    "SELECT ci.id AS item_id, {$ptSelect} {$unlinkedSelect}
                            c.id AS classroom_id, c.name AS room_name,
                            TRIM(c.campus) AS campus, {$buildingSelect}
                            c.location_id AS location_id,
                            ci.item_type AS item_type, ci.brand_model AS brand_model,
                            ci.serial AS serial, ci.quantity AS quantity
                     FROM classroom_items ci
                     JOIN classrooms c ON c.id = ci.classroom_id
                     {$join}
                     WHERE ci.quantity > 0 AND {$cond}
                     ORDER BY c.campus ASC, c.name ASC, ci.id ASC"
                );
                $out['unlinked_items'] = $this->db->resultSet() ?: [];
            } catch (Throwable $e) {
                error_log('[DeviceSpec::rasdExtras items] ' . $e->getMessage());
            }
        }

        return $out;
    }

    /**
     * بنود «رصد العهد العينية»: تقرير الإدارة هو الأصل، فالبند
     * (رقم الصنف + اسم العين كما بالتقرير حرفياً) سجل مستقل تُربط
     * به أنواع النظام (نوع واحد لبند واحد كحد أقصى)، ورصيد البند
     * محسوب من أنواعه المرتبطة. إنشاء تلقائي بقواعد قديمة.
     */
    public function ensureRasdSchema(): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `rasd_items` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `item_number` VARCHAR(64) NULL,
                `name` VARCHAR(255) NOT NULL,
                `official_balance` INT NULL,
                `location` VARCHAR(255) NOT NULL DEFAULT '',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_rasd_item_number` (`item_number`),
                KEY `idx_rasd_item_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            $this->db->query("CREATE TABLE IF NOT EXISTS `rasd_item_specs` (
                `item_id` INT UNSIGNED NOT NULL,
                `spec_id` INT UNSIGNED NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`spec_id`),
                KEY `idx_rasd_link_item` (`item_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            foreach (['official_balance' => 'INT NULL',
                      'location' => "VARCHAR(255) NOT NULL DEFAULT ''"] as $col => $def) {
                if ($this->tableExists('rasd_items') && !$this->columnExists('rasd_items', $col)) {
                    $this->db->query("ALTER TABLE `rasd_items` ADD COLUMN `{$col}` {$def}");
                    $this->db->execute();
                }
            }
            return $ready = $this->tableExists('rasd_items') && $this->tableExists('rasd_item_specs');
        } catch (Throwable $e) {
            error_log('[DeviceSpec::ensureRasdSchema] ' . $e->getMessage());
            return false;
        }
    }

    /** رقم صنف البند: نص كما بالتقرير (أصفار بادئة محفوظة)، فارغ = null */
    public static function cleanRasdItemNumber($value): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', trim((string)($value ?? ''))) ?? '');
        $v = mb_substr($v, 0, 64);
        return $v === '' ? null : $v;
    }

    /** كل بنود التقرير مرتبة برقم الصنف ثم الاسم (بلا رقم أخيراً) */
    public function rasdItems(): array
    {
        if (!$this->ensureRasdSchema()) {
            return [];
        }
        try {
            $this->db->query("SELECT * FROM rasd_items
                              ORDER BY (item_number IS NULL OR item_number = '') ASC,
                                       item_number ASC, name ASC, id ASC");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[DeviceSpec::rasdItems] ' . $e->getMessage());
            return [];
        }
    }

    /** خريطة الربط: spec_id => item_id */
    public function rasdLinks(): array
    {
        if (!$this->ensureRasdSchema()) {
            return [];
        }
        try {
            $this->db->query("SELECT item_id, spec_id FROM rasd_item_specs");
            $map = [];
            foreach ($this->db->resultSet() ?: [] as $r) {
                $map[(int)$r->spec_id] = (int)$r->item_id;
            }
            return $map;
        } catch (Throwable $e) {
            error_log('[DeviceSpec::rasdLinks] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * إنشاء/تعديل بند تقرير. يرجع id أو 0، و-1 عند تعارض رقم الصنف
     * مع بند آخر حتى تعرض الواجهة رسالة واضحة بدل فشل صامت.
     */
    public function saveRasdItem(int $id, $itemNumber, string $name, array $extra = []): int
    {
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', trim($name)) ?? ''), 0, 255);
        if ($name === '' || !$this->ensureRasdSchema()) {
            return 0;
        }
        $number = self::cleanRasdItemNumber($itemNumber);
        try {
            if ($number !== null) {
                $this->db->query("SELECT id FROM rasd_items WHERE item_number = :n LIMIT 1");
                $this->db->bind(':n', $number);
                $clash = $this->db->single();
                if ($clash && (int)$clash->id !== $id) {
                    return -1;
                }
            }
            $hasOfficial = array_key_exists('official_balance', $extra)
                && $this->columnExists('rasd_items', 'official_balance');
            $hasLocation = array_key_exists('location', $extra)
                && $this->columnExists('rasd_items', 'location');
            $official = $hasOfficial && $extra['official_balance'] !== null
                && $extra['official_balance'] !== ''
                ? max(0, (int)$extra['official_balance']) : null;
            $location = $hasLocation
                ? mb_substr(trim((string)$extra['location']), 0, 255) : '';
            if ($id > 0) {
                $sets = 'item_number = :n, name = :name'
                    . ($hasOfficial ? ', official_balance = :official' : '')
                    . ($hasLocation ? ', location = :location' : '');
                $this->db->query("UPDATE rasd_items SET {$sets} WHERE id = :id");
                $this->db->bind(':n', $number);
                $this->db->bind(':name', $name);
                if ($hasOfficial) $this->db->bind(':official', $official);
                if ($hasLocation) $this->db->bind(':location', $location);
                $this->db->bind(':id', $id);
                if (!$this->db->execute()) return 0;
                if ($this->db->rowCount() > 0) return $id;
                // صفر صفوف: إما بلا تغيير فعلي أو حُذف البند بينياً
                $this->db->query("SELECT id FROM rasd_items WHERE id = :id LIMIT 1");
                $this->db->bind(':id', $id);
                return $this->db->single() ? $id : 0;
            }
            $cols = 'item_number, name'
                . ($hasOfficial ? ', official_balance' : '')
                . ($hasLocation ? ', location' : '');
            $vals = ':n, :name'
                . ($hasOfficial ? ', :official' : '')
                . ($hasLocation ? ', :location' : '');
            $this->db->query("INSERT INTO rasd_items ({$cols}) VALUES ({$vals})");
            $this->db->bind(':n', $number);
            $this->db->bind(':name', $name);
            if ($hasOfficial) $this->db->bind(':official', $official);
            if ($hasLocation) $this->db->bind(':location', $location);
            $this->db->execute();
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log('[DeviceSpec::saveRasdItem] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * حفظ بنود مستوردة دفعة واحدة بمعاملة واحدة: إما كلها أو لا شيء.
     * كل صف: id (0=جديد)، item_number، name، official_balance، location.
     *
     * @return array{created:int,updated:int}
     */
    public function importRasdItems(array $rows): array
    {
        $out = ['created' => 0, 'updated' => 0];
        if ($rows === [] || !$this->ensureRasdSchema()) {
            return $out;
        }
        $pdo = method_exists($this->db, 'getConnection') ? $this->db->getConnection() : null;
        $ownTx = $pdo && !$pdo->inTransaction();
        try {
            if ($ownTx) $this->db->beginTransaction();
            foreach ($rows as $row) {
                $id = (int)($row['id'] ?? 0);
                // عمود غائب بالملف لا يمسح قيمة محفوظة: مرّر الحاضر فقط
                $extra = [];
                if (array_key_exists('official_balance', $row)) {
                    $extra['official_balance'] = $row['official_balance'];
                }
                if (array_key_exists('location', $row)) {
                    $extra['location'] = (string)$row['location'];
                }
                $result = $this->saveRasdItem($id, $row['item_number'] ?? '',
                    (string)($row['name'] ?? ''), $extra);
                if ($result <= 0) {
                    throw new RuntimeException('rasd import row failed');
                }
                $id > 0 ? $out['updated']++ : $out['created']++;
            }
            if ($ownTx) $this->db->commit();
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) $this->db->rollBack();
            error_log('[DeviceSpec::importRasdItems] ' . $e->getMessage());
            return ['created' => 0, 'updated' => 0];
        }
        return $out;
    }

    /** حذف بند وروابطه (الأنواع نفسها لا تُمس وترجع غير مطابقة) */
    public function deleteRasdItem(int $id): bool
    {
        if ($id <= 0 || !$this->ensureRasdSchema()) {
            return false;
        }
        try {
            $this->db->query("DELETE FROM rasd_item_specs WHERE item_id = :id");
            $this->db->bind(':id', $id);
            $this->db->execute();
            $this->db->query("DELETE FROM rasd_items WHERE id = :id");
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute() && $this->db->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('[DeviceSpec::deleteRasdItem] ' . $e->getMessage());
            return false;
        }
    }

    /** ربط نوع ببند؛ نوع مربوط ببند آخر لا يُنقل بصمت (فكّ أولاً) */
    public function linkSpecToRasdItem(int $itemId, int $specId): bool
    {
        if ($itemId <= 0 || $specId <= 0 || !$this->ensureRasdSchema()) {
            return false;
        }
        try {
            $this->db->query("SELECT id FROM rasd_items WHERE id = :id LIMIT 1");
            $this->db->bind(':id', $itemId);
            if (!$this->db->single()) return false;
            $this->db->query("SELECT id FROM device_specs WHERE id = :id LIMIT 1");
            $this->db->bind(':id', $specId);
            if (!$this->db->single()) return false;
            $this->db->query("SELECT item_id FROM rasd_item_specs WHERE spec_id = :spec LIMIT 1");
            $this->db->bind(':spec', $specId);
            $existingLink = $this->db->single();
            if ($existingLink && (int)$existingLink->item_id !== $itemId) {
                return false;
            }
            $this->db->query("INSERT INTO rasd_item_specs (item_id, spec_id) VALUES (:item, :spec)
                              ON DUPLICATE KEY UPDATE item_id = VALUES(item_id)");
            $this->db->bind(':item', $itemId);
            $this->db->bind(':spec', $specId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[DeviceSpec::linkSpecToRasdItem] ' . $e->getMessage());
            return false;
        }
    }

    public function unlinkSpecFromRasdItem(int $specId): bool
    {
        if ($specId <= 0 || !$this->ensureRasdSchema()) {
            return false;
        }
        try {
            $this->db->query("DELETE FROM rasd_item_specs WHERE spec_id = :spec");
            $this->db->bind(':spec', $specId);
            return (bool)$this->db->execute() && $this->db->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('[DeviceSpec::unlinkSpecFromRasdItem] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * استخدام البطاقات موزعاً على المقرات: صف لكل (بطاقة، مقر)
     * بعدد مجموعات المعامل والأجهزة في ذلك المقر فقط.
     *
     * @return array<int,object> spec_id, campus, groups_count, devices_count
     */
    public function campusUsage(): array
    {
        if (!$this->tableExists('lab_device_groups') || !$this->tableExists('labs')) {
            return [];
        }
        try {
            $this->db->query(
                "SELECT g.spec_id AS spec_id, TRIM(l.campus) AS campus,
                        COUNT(*) AS groups_count,
                        COALESCE(SUM(g.device_count),0) AS devices_count
                 FROM lab_device_groups g
                 JOIN labs l ON l.id = g.lab_id
                 WHERE g.spec_id IS NOT NULL AND TRIM(l.campus) <> ''
                 GROUP BY g.spec_id, TRIM(l.campus)
                 ORDER BY campus ASC"
            );
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[DeviceSpec::campusUsage] ' . $e->getMessage());
            return [];
        }
    }

    public function getById(int $id)
    {
        if ($id <= 0) {
            return null;
        }
        $this->db->query("SELECT * FROM device_specs WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single() ?: null;
    }

    public function findByHash(string $hash)
    {
        $this->db->query("SELECT * FROM device_specs WHERE spec_hash = :h LIMIT 1");
        $this->db->bind(':h', $hash);
        return $this->db->single() ?: null;
    }

    private function bindFields(array $n): void
    {
        foreach (self::FIELDS as $f) {
            $this->db->bind(':' . $f, $n[$f]);
        }
        $this->db->bind(':spec_hash', self::hashFor($n));
    }

    public function create(array $data): int
    {
        $n = self::normalize($data);
        if ($n['name'] === '') {
            return 0;
        }
        $existing = $this->findByHash(self::hashFor($n));
        if ($existing) {
            return (int)$existing->id;
        }
        try {
            $cols = implode(', ', self::FIELDS);
            $vals = ':' . implode(', :', self::FIELDS);
            $this->db->query("INSERT INTO device_specs ({$cols}, spec_hash) VALUES ({$vals}, :spec_hash)");
            $this->bindFields($n);
            $this->db->execute();
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log('[DeviceSpec::create] ' . $e->getMessage());
            try {
                $existing = $this->findByHash(self::hashFor($n));
            } catch (Throwable $e2) {
                error_log('[DeviceSpec::create lookup] ' . $e2->getMessage());
                $existing = null;
            }
            return $existing ? (int)$existing->id : 0;
        }
    }

    /** إيجاد بطاقة مطابقة أو إنشاؤها، وتعبئة الحقول الفارغة في الموجودة */
    public function findOrCreate(array $data): int
    {
        $n = self::normalize($data);
        if ($n['name'] === '') {
            return 0;
        }
        $existing = $this->findByHash(self::hashFor($n));
        if (!$existing) {
            // مطابقة بالاسم فقط إذا كانت المواصفات الواردة فارغة جزئياً
            $this->db->query("SELECT * FROM device_specs WHERE LOWER(name) = :n ORDER BY id ASC LIMIT 1");
            $this->db->bind(':n', mb_strtolower($n['name']));
            $byName = $this->db->single() ?: null;
            $incomingSpecs = array_filter(array_intersect_key($n, array_flip(self::SPEC_FIELDS)), fn($v) => trim((string)$v) !== '');
            if ($byName && $incomingSpecs === []) {
                return (int)$byName->id;
            }
            return $this->create($n);
        }
        // تعبئة الفارغ فقط دون طمس بيانات البطاقة
        $fill = [];
        foreach (self::FIELDS as $f) {
            if (trim((string)($existing->$f ?? '')) === '' && trim((string)($n[$f] ?? '')) !== '') {
                $fill[$f] = $n[$f];
            }
        }
        if ($fill) {
            $merged = self::normalize(array_merge((array)$existing, $fill));
            $newHash = self::hashFor($merged);
            $clash = $this->findByHash($newHash);
            $sets = implode(', ', array_map(fn($f) => "`{$f}` = :{$f}", array_keys($fill)));
            if (!$clash || (int)$clash->id === (int)$existing->id) {
                $sets .= ", spec_hash = :spec_hash";
            }
            try {
                $this->db->query("UPDATE device_specs SET {$sets} WHERE id = :id");
                foreach ($fill as $f => $v) {
                    $this->db->bind(':' . $f, $v);
                }
                if (!$clash || (int)$clash->id === (int)$existing->id) {
                    $this->db->bind(':spec_hash', $newHash);
                }
                $this->db->bind(':id', (int)$existing->id);
                $this->db->execute();
            } catch (Throwable $e) {
            }
        }
        return (int)$existing->id;
    }

    public function update(int $id, array $data): bool
    {
        $n = self::normalize($data);
        if ($id <= 0 || $n['name'] === '') {
            return false;
        }
        $hash = self::hashFor($n);
        $clash = $this->findByHash($hash);
        if ($clash && (int)$clash->id !== $id) {
            return false;
        }
        try {
            $sets = implode(', ', array_map(fn($f) => "`{$f}` = :{$f}", self::FIELDS));
            $this->db->query("UPDATE device_specs SET {$sets}, spec_hash = :spec_hash WHERE id = :id");
            $this->bindFields($n);
            $this->db->bind(':id', $id);
            if (!$this->db->execute()) {
                return false;
            }
        } catch (Throwable $e) {
            error_log('[DeviceSpec::update] ' . $e->getMessage());
            return false;
        }
        $this->propagate($id, $n);
        return true;
    }

    /** انعكاس تعديل البطاقة على المجموعات والأصول المرتبطة */
    private function propagate(int $id, array $n): void
    {
        if ($this->tableExists('lab_device_groups')) {
            try {
                $this->db->query("SELECT id, monitor_type FROM lab_device_groups WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $groups = $this->db->resultSet() ?: [];
                foreach ($groups as $g) {
                    $groupData = [
                        'device_type' => $n['name'], 'cpu' => $n['cpu'], 'gpu' => $n['gpu'],
                        'ram' => $n['ram'], 'storage' => $n['storage'], 'psu' => $n['psu'],
                        'os' => $n['os'], 'network' => $n['network'],
                        'monitor_type' => (string)($g->monitor_type ?? ''),
                    ];
                    $groupHash = class_exists('Lab') && method_exists('Lab', 'specHash')
                        ? Lab::specHash($groupData)
                        : sha1(implode('|', array_map(fn($v) => mb_strtolower(trim((string)$v)), $groupData)));
                    $this->db->query("UPDATE lab_device_groups SET
                        device_type = :device_type, cpu = :cpu, gpu = :gpu, ram = :ram,
                        storage = :storage, psu = :psu, os = :os, network = :network,
                        spec_hash = :spec_hash WHERE id = :gid");
                    foreach (['device_type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $f) {
                        $this->db->bind(':' . $f, $groupData[$f]);
                    }
                    $this->db->bind(':spec_hash', $groupHash);
                    $this->db->bind(':gid', (int)$g->id);
                    try {
                        $this->db->execute();
                    } catch (Throwable $e) {
                        // تعارض بصمة داخل نفس المعمل: حدّث بدون البصمة
                        $this->db->query("UPDATE lab_device_groups SET
                            device_type = :device_type, cpu = :cpu, gpu = :gpu, ram = :ram,
                            storage = :storage, psu = :psu, os = :os, network = :network
                            WHERE id = :gid");
                        foreach (['device_type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $f) {
                            $this->db->bind(':' . $f, $groupData[$f]);
                        }
                        $this->db->bind(':gid', (int)$g->id);
                        $this->db->execute();
                    }
                }
            } catch (Throwable $e) {
                error_log('[DeviceSpec::propagate groups] ' . $e->getMessage());
            }
        }
        if ($this->tableExists('assets')) {
            try {
                // الموديل/الماركة/النوع من البطاقة، وقيم التجاوز الخاصة بالأصل تبقى
                $this->db->query("UPDATE assets SET model = :model,
                    brand = CASE WHEN :brand <> '' THEN :brand ELSE brand END,
                    type = CASE WHEN :type <> '' THEN :type ELSE type END
                    WHERE spec_id = :id");
                $this->db->bind(':model', $n['name']);
                $this->db->bind(':brand', $n['brand']);
                $this->db->bind(':type', $n['type']);
                $this->db->bind(':id', $id);
                $this->db->execute();
            } catch (Throwable $e) {
                error_log('[DeviceSpec::propagate assets] ' . $e->getMessage());
            }
        }
    }

    public function usageCounts(int $id): array
    {
        $out = ['assets' => 0, 'groups' => 0, 'devices' => 0, 'classrooms' => 0, 'classroom_devices' => 0, 'places' => 0, 'place_devices' => 0];
        try {
            if ($this->tableExists('assets')) {
                $this->db->query("SELECT COUNT(*) AS c FROM assets WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $out['assets'] = (int)($this->db->single()->c ?? 0);
            }
            if ($this->tableExists('lab_device_groups')) {
                $this->db->query("SELECT COUNT(*) AS c, COALESCE(SUM(device_count),0) AS d
                                  FROM lab_device_groups WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $row = $this->db->single();
                $out['groups'] = (int)($row->c ?? 0);
                $out['devices'] = (int)($row->d ?? 0);
            }
            if ($this->tableExists('classroom_items') && $this->columnExists('classroom_items', 'spec_id')) {
                $hasPt = $this->tableExists('classrooms') && $this->columnExists('classrooms', 'place_type');
                $pt = $hasPt ? "COALESCE(NULLIF(c.place_type,''),'classroom')" : "'classroom'";
                $join = $hasPt ? 'LEFT JOIN classrooms c ON c.id = ci.classroom_id' : '';
                $this->db->query("SELECT
                        COUNT(DISTINCT CASE WHEN {$pt} = 'classroom' THEN ci.classroom_id END) AS c,
                        COALESCE(SUM(CASE WHEN {$pt} = 'classroom' THEN ci.quantity ELSE 0 END),0) AS d,
                        COUNT(DISTINCT CASE WHEN {$pt} IN ('warehouse','office') THEN ci.classroom_id END) AS pc,
                        COALESCE(SUM(CASE WHEN {$pt} IN ('warehouse','office') THEN ci.quantity ELSE 0 END),0) AS pd
                                  FROM classroom_items ci {$join} WHERE ci.spec_id = :id");
                $this->db->bind(':id', $id);
                $row = $this->db->single();
                $out['classrooms'] = (int)($row->c ?? 0);
                $out['classroom_devices'] = (int)($row->d ?? 0);
                $out['places'] = (int)($row->pc ?? 0);
                $out['place_devices'] = (int)($row->pd ?? 0);
            }
        } catch (Throwable $e) {
        }
        return $out;
    }


    /** نقل روابط توافق قطع الغيار من نوع مدموج إلى الباقي (بدون تكرار) */
    private function repointCompatLinks(int $keeperId, int $dupId): void
    {
        if (!$this->tableExists('spare_part_compat')) {
            return;
        }
        $this->db->query("INSERT IGNORE INTO spare_part_compat (part_id, spec_id, note, created_by)
                          SELECT part_id, :keep, note, created_by
                          FROM spare_part_compat WHERE spec_id = :dup");
        $this->db->bind(':keep', $keeperId);
        $this->db->bind(':dup', $dupId);
        $this->db->execute();
        $this->db->query("DELETE FROM spare_part_compat WHERE spec_id = :dup");
        $this->db->bind(':dup', $dupId);
        $this->db->execute();
    }

    public function delete(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        try {
            // نوع مستخدم بمجموعات معامل لا يُحذف: الـbackfill سيعيده فوراً
            if ($this->tableExists('lab_device_groups')) {
                $this->db->query("SELECT COUNT(*) AS c FROM lab_device_groups WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                if ((int)($this->db->single()->c ?? 0) > 0) {
                    return false;
                }
            }
            // ونوع مستخدم بعناصر قاعات لا يُحذف أيضاً حتى لا يضيع
            // الربط بصمت: يفك المستخدم الربط أو يغيّر النوع أولاً
            if ($this->tableExists('classroom_items') && $this->columnExists('classroom_items', 'spec_id')) {
                $this->db->query("SELECT COUNT(*) AS c FROM classroom_items WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                if ((int)($this->db->single()->c ?? 0) > 0) {
                    return false;
                }
            }
            if ($this->tableExists('assets')) {
                $this->db->query("UPDATE assets SET spec_id = NULL WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $this->db->execute();
            }
            if ($this->tableExists('lab_device_groups')) {
                $this->db->query("UPDATE lab_device_groups SET spec_id = NULL WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $this->db->execute();
            }
            if ($this->tableExists('spare_part_compat')) {
                $this->db->query("DELETE FROM spare_part_compat WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $this->db->execute();
            }
            if ($this->tableExists('rasd_item_specs')) {
                $this->db->query("DELETE FROM rasd_item_specs WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $this->db->execute();
            }
            $this->db->query("DELETE FROM device_specs WHERE id = :id");
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[DeviceSpec::delete] ' . $e->getMessage());
            return false;
        }
    }

    /** ربط مجموعة معمل ببطاقة الكتالوج (إنشاء عند الحاجة) */
    public function linkLabGroup(int $groupId, array $group): int
    {
        $specId = (int)($group['spec_id'] ?? 0);
        if ($specId <= 0 || !$this->getById($specId)) {
            $specId = $this->findOrCreate($group);
        }
        if ($specId > 0 && $groupId > 0 && $this->tableExists('lab_device_groups')) {
            try {
                $this->db->query("UPDATE lab_device_groups SET spec_id = :sid WHERE id = :id");
                $this->db->bind(':sid', $specId);
                $this->db->bind(':id', $groupId);
                $this->db->execute();
            } catch (Throwable $e) {
            }
        }
        return $specId;
    }


    /**
     * إصلاح ذاتي: روابط spec_id المعلّقة التي تشير لبطاقة محذوفة
     * (مثلاً بعد تصفير يدوي لجدول device_specs) تُصفَّر حتى يعيد
     * الـbackfill إنشاء البطاقة وربطها بدل تخطي المجموعة للأبد.
     */
    public function healDanglingSpecLinks(): int
    {
        $healed = 0;
        foreach (['lab_device_groups', 'assets'] as $tbl) {
            if (!$this->tableExists($tbl) || !$this->columnExists($tbl, 'spec_id')) {
                continue;
            }
            try {
                $this->db->query("UPDATE `{$tbl}` x
                                  LEFT JOIN device_specs ds ON ds.id = x.spec_id
                                  SET x.spec_id = NULL
                                  WHERE x.spec_id IS NOT NULL AND ds.id IS NULL");
                $this->db->execute();
                $healed += max(0, (int)$this->db->rowCount());
            } catch (Throwable $e) {
                error_log("[DeviceSpec::healDanglingSpecLinks {$tbl}] " . $e->getMessage());
            }
        }
        return $healed;
    }

    private const NORMALIZE_STAMP_KEY = 'spec_format_normalize_v1';
    private static bool $normalizeChecked = false;

    private function normalizeStampDone(): bool
    {
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `system_settings` (
                `setting_key` VARCHAR(100) PRIMARY KEY,
                `setting_value` TEXT NULL,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            $this->db->query("SELECT setting_value FROM system_settings WHERE setting_key = :k LIMIT 1");
            $this->db->bind(':k', self::NORMALIZE_STAMP_KEY);
            $row = $this->db->single();
            return $row && (string)$row->setting_value === '1';
        } catch (Throwable $e) {
            return false;
        }
    }

    private function markNormalizeDone(): void
    {
        $this->db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:k, '1')
                          ON DUPLICATE KEY UPDATE setting_value = '1'");
        $this->db->bind(':k', self::NORMALIZE_STAMP_KEY);
        $this->db->execute();
    }

    /**
     * تنظيف لمرة واحدة (مختوم بإعداد): توحيد صيغ المواصفات القائمة في
     * البطاقات ومجموعات المعامل والأصول، ودمج البطاقات التي تصبح متطابقة
     * مع إعادة توجيه روابطها. آمن لإعادة التشغيل: الختم يمنع التكرار،
     * وكل خطوة idempotent بذاتها.
     */
    public function normalizeExistingFormats(): array
    {
        $counts = [
            'cards_scanned' => 0, 'cards_updated' => 0, 'cards_merged' => 0,
            'groups_scanned' => 0, 'groups_updated' => 0, 'groups_merged' => 0,
            'assets_scanned' => 0, 'assets_updated' => 0, 'links_repointed' => 0,
        ];
        if (self::$normalizeChecked) {
            return $counts;
        }
        self::$normalizeChecked = true;
        $pdo = method_exists($this->db, 'getConnection') ? $this->db->getConnection() : null;
        $ownTx = false;
        try {
            if ($this->normalizeStampDone()) {
                return $counts;
            }
            // الدمج/الحذف ذرّي: فشل أي خطوة يرجّع كل شيء بدل فقدان أعداد
            if ($pdo && !$pdo->inTransaction()) {
                $this->db->beginTransaction();
                $ownTx = true;
            }
            $hasAssets = $this->tableExists('assets');
            $hasGroups = $this->tableExists('lab_device_groups');
            $hasClassroomItems = $this->tableExists('classroom_items')
                && $this->columnExists('classroom_items', 'spec_id');
            // روابط معلّقة لبطاقات محذوفة تُصفَّر قبل أي دمج/تطبيع
            $this->healDanglingSpecLinks();

            // ---- 1) البطاقات: تطبيع + دمج المتطابقة بعد التوحيد ----
            $this->db->query("SELECT * FROM device_specs ORDER BY id ASC");
            $cards = $this->db->resultSet() ?: [];
            $counts['cards_scanned'] = count($cards);
            $byHash = [];
            foreach ($cards as $card) {
                $n = self::normalize((array)$card);
                $byHash[self::hashFor($n)][] = ['row' => $card, 'norm' => $n];
            }
            foreach ($byHash as $hash => $items) {
                // الباقية: الأكثر استخداماً ثم الأكمل ثم الأقدم
                $keeper = $items[0];
                $keeperScore = -1;
                foreach ($items as $item) {
                    $usage = $this->usageCounts((int)$item['row']->id);
                    $complete = count(array_filter($item['norm'], fn($v) => trim((string)($v ?? '')) !== ''));
                    $score = ($usage['assets'] + $usage['groups'] + ($usage['classrooms'] ?? 0)) * 100 + $complete;
                    if ($score > $keeperScore) {
                        $keeperScore = $score;
                        $keeper = $item;
                    }
                }
                $keeperId = (int)$keeper['row']->id;
                $merged = $keeper['norm'];
                foreach ($items as $item) {
                    $dupId = (int)$item['row']->id;
                    if ($dupId === $keeperId) continue;
                    // تعبئة الفارغ في الباقية من المدموجة (الملاحظات خصوصاً)
                    foreach (self::FIELDS as $f) {
                        if (trim((string)($merged[$f] ?? '')) === '' && trim((string)($item['norm'][$f] ?? '')) !== '') {
                            $merged[$f] = $item['norm'][$f];
                        }
                    }
                    foreach (['assets', 'lab_device_groups', 'classroom_items'] as $tbl) {
                        if (($tbl === 'assets' && !$hasAssets)
                            || ($tbl === 'lab_device_groups' && !$hasGroups)
                            || ($tbl === 'classroom_items' && !$hasClassroomItems)) continue;
                        $this->db->query("UPDATE `{$tbl}` SET spec_id = :keep WHERE spec_id = :dup");
                        $this->db->bind(':keep', $keeperId);
                        $this->db->bind(':dup', $dupId);
                        $this->db->execute();
                        $counts['links_repointed'] += max(0, (int)$this->db->rowCount());
                    }
                    $this->repointCompatLinks($keeperId, $dupId);
                // ربط بند الرصد ينتقل للباقية إن لم تكن مربوطة، وإلا يُحذف
                // رابط المدموجة حتى لا يبقى يتيماً (نوع واحد لبند واحد)
                if ($this->tableExists('rasd_item_specs')) {
                    $this->db->query("INSERT IGNORE INTO rasd_item_specs (item_id, spec_id)
                                      SELECT item_id, :keep FROM rasd_item_specs WHERE spec_id = :dup");
                    $this->db->bind(':keep', $keeperId);
                    $this->db->bind(':dup', $dupId);
                    $this->db->execute();
                    $this->db->query("DELETE FROM rasd_item_specs WHERE spec_id = :dup");
                    $this->db->bind(':dup', $dupId);
                    $this->db->execute();
                }
                    $this->db->query("DELETE FROM device_specs WHERE id = :id");
                    $this->db->bind(':id', $dupId);
                    $this->db->execute();
                    $counts['cards_merged']++;
                }
                $changed = (string)($keeper['row']->spec_hash ?? '') !== $hash;
                foreach (self::FIELDS as $f) {
                    if ((string)($keeper['row']->$f ?? '') !== (string)($merged[$f] ?? '')) $changed = true;
                }
                if ($changed) {
                    $sets = implode(', ', array_map(fn($f) => "`{$f}` = :{$f}", self::FIELDS));
                    $this->db->query("UPDATE device_specs SET {$sets}, spec_hash = :spec_hash WHERE id = :id");
                    foreach (self::FIELDS as $f) {
                        $this->db->bind(':' . $f, $merged[$f]);
                    }
                    $this->db->bind(':spec_hash', $hash);
                    $this->db->bind(':id', $keeperId);
                    $this->db->execute();
                    $counts['cards_updated']++;
                }
            }

            // ---- 2) مجموعات المعامل: تطبيع + دمج المتطابقة داخل نفس المعمل ----
            if ($hasGroups) {
                $this->db->query("SELECT * FROM lab_device_groups ORDER BY lab_id ASC, id ASC");
                $groups = $this->db->resultSet() ?: [];
                $counts['groups_scanned'] = count($groups);
                $byLabHash = [];
                foreach ($groups as $g) {
                    $data = self::normalizeSpecFields((array)$g);
                    $data['device_type'] = self::cleanSpecValue((string)($g->device_type ?? ''));
                    $hash = class_exists('Lab') && method_exists('Lab', 'specHash')
                        ? Lab::specHash($data)
                        : sha1(implode('|', array_map(
                            fn($f) => mb_strtolower(trim((string)($data[$f] ?? ''))),
                            ['device_type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network', 'monitor_type']
                        )));
                    $byLabHash[(int)$g->lab_id . '|' . $hash][] = ['row' => $g, 'data' => $data, 'hash' => $hash];
                }
                foreach ($byLabHash as $items) {
                    $keeper = $items[0];
                    $data = $keeper['data'];
                    $deviceCount = 0;
                    $monitorCount = 0;
                    foreach ($items as $item) {
                        $deviceCount += (int)($item['row']->device_count ?? 0);
                        $monitorCount += (int)($item['row']->monitor_count ?? 0);
                        foreach (['monitor_type', 'upgrade_status', 'windows', 'software', 'notes', 'spec_id'] as $f) {
                            if (trim((string)($data[$f] ?? '')) === '' && trim((string)($item['data'][$f] ?? '')) !== '') {
                                $data[$f] = $item['data'][$f];
                            }
                        }
                        if ((int)$item['row']->id !== (int)$keeper['row']->id) {
                            $this->db->query("DELETE FROM lab_device_groups WHERE id = :id");
                            $this->db->bind(':id', (int)$item['row']->id);
                            $this->db->execute();
                            $counts['groups_merged']++;
                        }
                    }
                    $changed = count($items) > 1
                        || (string)($keeper['row']->spec_hash ?? '') !== $keeper['hash'];
                    foreach (array_merge(['device_type', 'windows'], self::SPEC_FIELDS) as $f) {
                        if ((string)($keeper['row']->$f ?? '') !== (string)($data[$f] ?? '')) $changed = true;
                    }
                    if ($changed) {
                        $this->db->query("UPDATE lab_device_groups SET
                            device_type = :device_type, cpu = :cpu, gpu = :gpu, ram = :ram,
                            storage = :storage, psu = :psu, os = :os, network = :network,
                            windows = :windows, monitor_type = :monitor_type,
                            upgrade_status = :upgrade_status, software = :software, notes = :notes,
                            device_count = :device_count, monitor_count = :monitor_count,
                            spec_id = :spec_id, spec_hash = :spec_hash
                            WHERE id = :id");
                        foreach (['device_type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network',
                                  'windows', 'monitor_type', 'upgrade_status'] as $f) {
                            $this->db->bind(':' . $f, mb_substr(trim((string)($data[$f] ?? '')), 0, 190));
                        }
                        foreach (['software', 'notes'] as $f) {
                            $v = trim((string)($data[$f] ?? ''));
                            $this->db->bind(':' . $f, $v !== '' ? $v : null);
                        }
                        $this->db->bind(':device_count', $deviceCount);
                        $this->db->bind(':monitor_count', $monitorCount);
                        $sid = (int)($data['spec_id'] ?? 0);
                        $this->db->bind(':spec_id', $sid > 0 ? $sid : null);
                        $this->db->bind(':spec_hash', $keeper['hash']);
                        $this->db->bind(':id', (int)$keeper['row']->id);
                        $this->db->execute();
                        $counts['groups_updated']++;
                    }
                }
            }

            // ---- 3) الأصول: تطبيع قيم التجاوز الخاصة بكل أصل ----
            if ($hasAssets) {
                $cols = implode(', ', self::SPEC_FIELDS);
                $this->db->query("SELECT id, {$cols} FROM assets ORDER BY id ASC");
                $assets = $this->db->resultSet() ?: [];
                $counts['assets_scanned'] = count($assets);
                foreach ($assets as $a) {
                    $sets = [];
                    $vals = [];
                    foreach (self::SPEC_FIELDS as $f) {
                        $old = (string)($a->$f ?? '');
                        if (trim($old) === '') continue;
                        $new = self::normalizeField($f, $old);
                        if ($new !== $old) {
                            $sets[] = "`{$f}` = :{$f}";
                            $vals[$f] = $new;
                        }
                    }
                    if ($sets) {
                        $this->db->query("UPDATE assets SET " . implode(', ', $sets) . " WHERE id = :id");
                        foreach ($vals as $f => $v) {
                            $this->db->bind(':' . $f, $v);
                        }
                        $this->db->bind(':id', (int)$a->id);
                        $this->db->execute();
                        $counts['assets_updated']++;
                    }
                }
            }

            $this->markNormalizeDone();
            if ($ownTx) {
                $this->db->commit();
                $ownTx = false;
            }
            if (array_sum($counts) > $counts['cards_scanned'] + $counts['groups_scanned'] + $counts['assets_scanned']
                && class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'assets',
                    'action_type' => 'update',
                    'item_id'     => 0,
                    'item_name'   => 'أنواع الأجهزة ومواصفاتها',
                    'note'        => 'تم توحيد صيغ المواصفات: '
                        . "أنواع تم تحديثها {$counts['cards_updated']}، أنواع تم دمجها {$counts['cards_merged']}، "
                        . "مجموعات تم تحديثها {$counts['groups_updated']}، مجموعات تم دمجها {$counts['groups_merged']}، "
                        . "أصول تم تحديثها {$counts['assets_updated']}، روابط تم تغيير توجيهها {$counts['links_repointed']}",
                    'after_data'  => $counts,
                ]);
            }
        } catch (Throwable $e) {
            if ($ownTx && $pdo && $pdo->inTransaction()) {
                try { $this->db->rollBack(); } catch (Throwable $ignored) {}
            }
            // لا ختم عند الفشل: يعاد المحاولة بفتح الكتالوج التالي
            self::$normalizeChecked = false;
            error_log('[DeviceSpec::normalizeExistingFormats] ' . $e->getMessage());
        }
        return $counts;
    }

    /* ================= دمج البطاقات المتشابهة ================= */

    /** مفتاح موديل للمقارنة: بدون حالة أحرف/مسافات/ترقيم */
    private static function modelKey(string $name): string
    {
        $v = mb_strtolower(self::cleanSpecValue($name));
        // كلمات وصفية لا تميّز الموديل
        $v = preg_replace('/\b(desktop|laptop|notebook|pc|computer|workstation|all[\s\-]?in[\s\-]?one)\b/u', ' ', $v) ?? $v;
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $v) ?? '';
    }

    private static function fieldKey(string $field, $value): string
    {
        $v = self::normalizeField($field, (string)($value ?? ''));
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($v)) ?? '';
    }

    /** تشابه اسمين: نسبة similar_text أو احتواء أحدهما الآخر */
    private static function namesSimilar(string $a, string $b): bool
    {
        $ka = self::modelKey($a);
        $kb = self::modelKey($b);
        if ($ka === '' || $kb === '') {
            return false;
        }
        if ($ka === $kb) {
            return true;
        }
        // اختلاف أرقام الموديل (7010 مقابل 7020) يعني جهازاً مختلفاً لا صيغة كتابة
        preg_match_all('/\d+/', $ka, $na);
        preg_match_all('/\d+/', $kb, $nb);
        if ($na[0] !== [] && $nb[0] !== [] && $na[0] !== $nb[0]) {
            return false;
        }
        $short = mb_strlen($ka) <= mb_strlen($kb) ? $ka : $kb;
        $long  = $short === $ka ? $kb : $ka;
        if (mb_strlen($short) >= 5 && mb_strpos($long, $short) !== false) {
            return true;
        }
        similar_text($ka, $kb, $pct);
        return $pct >= 72.0;
    }

    /**
     * تعارض حقيقي بالمواصفات: نفس الحقل مكتوب بقيمتين مختلفتين
     * (كرت شاشة أو مزود طاقة أو نظام مثلاً). الفراغ لا يتعارض مع شيء.
     */
    private static function specsConflict($a, $b): bool
    {
        foreach (self::SPEC_FIELDS as $f) {
            $ka = self::fieldKey($f, $a->$f ?? '');
            $kb = self::fieldKey($f, $b->$f ?? '');
            if ($ka !== '' && $kb !== '' && $ka !== $kb) {
                return true;
            }
        }
        return false;
    }

    /**
     * أسباب تشابه بطاقتين (فارغة = لا تشابه يستحق الدمج):
     * - same_model: نفس الموديل بعد تجاهل الحالة/المسافات/الترقيم
     * - subset: نفس الموديل ومواصفات إحداهما جزء من الأخرى (لا تعارض)
     * - same_core_specs: نفس المعالج+الرام+الذاكرة مع اختلاف بسيط بالاسم
     */
    private static function similarityReasons($a, $b): array
    {
        $reasons = [];
        // أي تعارض حقيقي بالمواصفات يعني إصدارات مختلفة مشروعة،
        // لا تُقترح للدمج مهما تشابه الاسم أو المعالج والرام والذاكرة
        if (self::specsConflict($a, $b)) {
            return [];
        }
        $sameModel = self::modelKey((string)($a->name ?? '')) !== ''
            && self::modelKey((string)($a->name ?? '')) === self::modelKey((string)($b->name ?? ''));

        if ($sameModel) {
            $hasSpec = false;
            foreach (self::SPEC_FIELDS as $f) {
                if (self::fieldKey($f, $a->$f ?? '') !== '' || self::fieldKey($f, $b->$f ?? '') !== '') {
                    $hasSpec = true;
                    break;
                }
            }
            $reasons[] = $hasSpec ? 'subset' : 'same_model';
        } else {
            $coreSame = true;
            foreach (['cpu', 'ram', 'storage'] as $f) {
                $ka = self::fieldKey($f, $a->$f ?? '');
                $kb = self::fieldKey($f, $b->$f ?? '');
                if ($ka === '' || $ka !== $kb) {
                    $coreSame = false;
                    break;
                }
            }
            if ($coreSame && self::namesSimilar((string)($a->name ?? ''), (string)($b->name ?? ''))) {
                $reasons[] = 'same_core_specs';
            }
        }
        return $reasons;
    }

    /** مجموع أجهزة النوع: معامل + أصول + قاعات (بعد خصم المكرر) */
    public static function totalDevices($card): int
    {
        return max(0, (int)($card->devices_count ?? 0))
            + max(0, (int)($card->assets_count ?? 0))
            + max(0, (int)($card->classroom_devices ?? 0))
            + max(0, (int)($card->place_devices ?? 0));
    }

    private static function keeperScore($card): int
    {
        // الباقي المقترح هو الأكثر أجهزة فعلاً، لا الأكثر مجموعات:
        // مجموعة معمل وحدة قد فيها 41 جهازاً وتفوق مجموعتين فيهما 21
        $usage = self::totalDevices($card);
        $complete = 0;
        foreach (self::FIELDS as $f) {
            if (trim((string)($card->$f ?? '')) !== '') {
                $complete++;
            }
        }
        return $usage * 100 + $complete;
    }

    /**
     * مجموعات بطاقات يُشتبه أنها مكررة (أزواج متشابهة بدون تعارض مواصفات).
     * كل مجموعة: cards (مرتبة: المقترحة للبقاء أولاً)، reasons، keeper_id.
     */
    public function similarGroups(array $cards): array
    {
        $cards = array_values(array_filter($cards, fn($c) => (int)($c->id ?? 0) > 0));
        $n = count($cards);
        if ($n < 2) {
            return [];
        }
        // التجميع بسلسلة تشابه ممنوع إذا تعارضت المواصفات: لا ينضم
        // نوع لمجموعة إلا إذا لم يتعارض مع أي نوع فيها، فلا يصير
        // نوع وسيط جسراً يجمع نوعين مواصفاتهما مختلفة فعلاً
        $buckets = [];
        $bucketOf = [];
        $pairReasons = [];
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $reasons = self::similarityReasons($cards[$i], $cards[$j]);
                if ($reasons === []) {
                    continue;
                }
                $bi = $bucketOf[$i] ?? null;
                $bj = $bucketOf[$j] ?? null;
                if ($bi !== null && $bi === $bj) {
                    $pairReasons[] = [$i, $j, $reasons];
                    continue;
                }
                $membersI = $bi !== null ? $buckets[$bi] : [$i];
                $membersJ = $bj !== null ? $buckets[$bj] : [$j];
                $conflict = false;
                foreach ($membersI as $mi) {
                    foreach ($membersJ as $mj) {
                        if (self::specsConflict($cards[$mi], $cards[$mj])) {
                            $conflict = true;
                            break 2;
                        }
                    }
                }
                if ($conflict) {
                    continue;
                }
                if ($bi === null && $bj === null) {
                    $buckets[] = [$i, $j];
                    $bucketOf[$i] = $bucketOf[$j] = count($buckets) - 1;
                } elseif ($bj === null) {
                    $buckets[$bi][] = $j;
                    $bucketOf[$j] = $bi;
                } elseif ($bi === null) {
                    $buckets[$bj][] = $i;
                    $bucketOf[$i] = $bj;
                } else {
                    foreach ($buckets[$bj] as $m) {
                        $buckets[$bi][] = $m;
                        $bucketOf[$m] = $bi;
                    }
                    $buckets[$bj] = [];
                }
                $pairReasons[] = [$i, $j, $reasons];
            }
        }
        $buckets = array_values(array_filter($buckets, fn($b) => count($b) >= 2));
        $groups = [];
        foreach ($buckets as $idxs) {
            if (count($idxs) < 2) {
                continue;
            }
            $inGroup = array_flip($idxs);
            $reasons = [];
            foreach ($pairReasons as [$i, $j, $r]) {
                if (isset($inGroup[$i]) && isset($inGroup[$j])) {
                    foreach ($r as $reason) {
                        $reasons[$reason] = true;
                    }
                }
            }
            $groupCards = array_map(fn($i) => $cards[$i], $idxs);
            usort($groupCards, function ($a, $b) {
                $sa = self::keeperScore($a);
                $sb = self::keeperScore($b);
                return $sa !== $sb ? $sb <=> $sa : (int)$a->id <=> (int)$b->id;
            });
            $groups[] = [
                'cards'     => $groupCards,
                'reasons'   => array_keys($reasons),
                'keeper_id' => (int)$groupCards[0]->id,
            ];
        }
        usort($groups, fn($a, $b) => count($b['cards']) <=> count($a['cards']));
        return $groups;
    }

    /**
     * دمج بطاقات في بطاقة باقية: نقل روابط الأصول ومجموعات المعامل
     * وعناصر القاعات، تعبئة الحقول الفارغة في الباقية، ثم حذف
     * المدموجة وانعكاس الباقية — كلها بمعاملة واحدة.
     */
    public function mergeCards(int $keeperId, array $mergeIds): array
    {
        $result = ['ok' => false, 'merged' => 0, 'assets_moved' => 0, 'groups_moved' => 0,
                   'classroom_items_moved' => 0,
                   'keeper_name' => '', 'merged_names' => []];
        $mergeIds = array_values(array_unique(array_filter(
            array_map('intval', $mergeIds),
            fn($id) => $id > 0 && $id !== $keeperId
        )));
        if ($keeperId <= 0 || $mergeIds === []) {
            return $result;
        }
        $keeper = $this->getById($keeperId);
        if (!$keeper) {
            return $result;
        }
        $mergedCards = [];
        foreach ($mergeIds as $id) {
            $card = $this->getById($id);
            if ($card) {
                $mergedCards[] = $card;
            }
        }
        if ($mergedCards === []) {
            return $result;
        }
        $result['keeper_name'] = (string)($keeper->name ?? '');

        // تعبئة الفارغ في الباقية من المدموجة (والملاحظات تُلحق إن اختلفت)
        $filled = self::normalize((array)$keeper);
        foreach ($mergedCards as $card) {
            $norm = self::normalize((array)$card);
            foreach (self::FIELDS as $f) {
                if ($f === 'notes') {
                    continue;
                }
                if (trim((string)($filled[$f] ?? '')) === '' && trim((string)($norm[$f] ?? '')) !== '') {
                    $filled[$f] = $norm[$f];
                }
            }
            $note = trim((string)($norm['notes'] ?? ''));
            if ($note !== '' && mb_strpos((string)($filled['notes'] ?? ''), $note) === false) {
                $filled['notes'] = trim((string)($filled['notes'] ?? '') . "\n" . $note);
            }
        }

        $hasAssets = $this->tableExists('assets');
        $hasGroups = $this->tableExists('lab_device_groups');
        $hasClassroomItems = $this->tableExists('classroom_items')
            && $this->columnExists('classroom_items', 'spec_id');
        $hasSpecUnlinked = $hasClassroomItems
            && $this->columnExists('classroom_items', 'spec_unlinked');
        $pdo = method_exists($this->db, 'getConnection') ? $this->db->getConnection() : null;
        $ownTx = $pdo && !$pdo->inTransaction();
        try {
            if ($ownTx) {
                $this->db->beginTransaction();
            }
            foreach ($mergedCards as $card) {
                $dupId = (int)$card->id;
                if ($hasAssets) {
                    $this->db->query("UPDATE assets SET spec_id = :keep WHERE spec_id = :dup");
                    $this->db->bind(':keep', $keeperId);
                    $this->db->bind(':dup', $dupId);
                    $this->db->execute();
                    $result['assets_moved'] += max(0, (int)$this->db->rowCount());
                }
                if ($hasGroups) {
                    $this->db->query("UPDATE lab_device_groups SET spec_id = :keep WHERE spec_id = :dup");
                    $this->db->bind(':keep', $keeperId);
                    $this->db->bind(':dup', $dupId);
                    $this->db->execute();
                    $result['groups_moved'] += max(0, (int)$this->db->rowCount());
                }
                if ($hasClassroomItems) {
                    // ربط عناصر القاعات ينتقل للباقية مثل الأصول والمعامل،
                    // وإلا ضاع عدّاد «قاعات» عند حذف النوع المدموج
                    $clearUnlinked = $hasSpecUnlinked ? ', spec_unlinked = 0' : '';
                    $this->db->query("UPDATE classroom_items SET spec_id = :keep{$clearUnlinked} WHERE spec_id = :dup");
                    $this->db->bind(':keep', $keeperId);
                    $this->db->bind(':dup', $dupId);
                    $this->db->execute();
                    $result['classroom_items_moved'] += max(0, (int)$this->db->rowCount());
                }
                $this->repointCompatLinks($keeperId, $dupId);
                $this->db->query("DELETE FROM device_specs WHERE id = :id");
                $this->db->bind(':id', $dupId);
                $this->db->execute();
                $result['merged']++;
                $result['merged_names'][] = (string)($card->name ?? ('#' . $dupId));
            }
            // تحديث الباقية بالحقول المعبأة (البصمة تبقى إن تعارضت مع بطاقة ثالثة)
            $newHash = self::hashFor($filled);
            $clash = $this->findByHash($newHash);
            $sets = implode(', ', array_map(fn($f) => "`{$f}` = :{$f}", self::FIELDS));
            if (!$clash || (int)$clash->id === $keeperId) {
                $sets .= ", spec_hash = :spec_hash";
            }
            $this->db->query("UPDATE device_specs SET {$sets} WHERE id = :id");
            foreach (self::FIELDS as $f) {
                $this->db->bind(':' . $f, $filled[$f]);
            }
            if (!$clash || (int)$clash->id === $keeperId) {
                $this->db->bind(':spec_hash', $newHash);
            }
            $this->db->bind(':id', $keeperId);
            $this->db->execute();
            if ($ownTx) {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('[DeviceSpec::mergeCards] ' . $e->getMessage());
            return ['ok' => false, 'merged' => 0, 'assets_moved' => 0, 'groups_moved' => 0,
                    'classroom_items_moved' => 0,
                    'keeper_name' => $result['keeper_name'], 'merged_names' => []];
        }
        $this->propagate($keeperId, $filled);
        $result['ok'] = $result['merged'] > 0;
        return $result;
    }

    /** تحويل مواصفات مجموعات المعامل الحالية إلى بطاقات كتالوج بدون تكرار */
    public function backfillFromLabGroups(): int
    {
        if (!$this->tableExists('lab_device_groups')) {
            return 0;
        }
        // مجموعات مرتبطة ببطاقة محذوفة تُعامل كغير مرتبطة
        $this->healDanglingSpecLinks();
        $linked = 0;
        try {
            $this->db->query("SELECT g.* FROM lab_device_groups g
                              LEFT JOIN device_specs ds ON ds.id = g.spec_id
                              WHERE ds.id IS NULL AND TRIM(g.device_type) <> ''");
            $groups = $this->db->resultSet() ?: [];
            foreach ($groups as $g) {
                // خطأ مجموعة واحدة لا يوقف بقية المجموعات
                try {
                    $specId = $this->findOrCreate((array)$g);
                    if ($specId > 0) {
                        $this->db->query("UPDATE lab_device_groups SET spec_id = :sid WHERE id = :id");
                        $this->db->bind(':sid', $specId);
                        $this->db->bind(':id', (int)$g->id);
                        if ($this->db->execute() && (int)$this->db->rowCount() > 0) {
                            $linked++;
                        } else {
                            // لا يمر فشل الربط بصمت: يظهر بالسجل لتشخيصه
                            error_log('[DeviceSpec::backfill] link update affected 0 rows for group '
                                . (int)$g->id . ' -> spec ' . $specId);
                        }
                    } else {
                        error_log('[DeviceSpec::backfill] no spec created for group '
                            . (int)$g->id . ' (' . (string)($g->device_type ?? '') . ')');
                    }
                } catch (Throwable $e) {
                    error_log('[DeviceSpec::backfill group ' . (int)($g->id ?? 0) . '] ' . $e->getMessage());
                }
            }
        } catch (Throwable $e) {
            error_log('[DeviceSpec::backfill] ' . $e->getMessage());
        }
        return $linked;
    }

    /* ================= تصنيف قوة الجهاز (Tier) =================
     * درجة 0-100 من ثلاثة عناصر: المعالج 50% + الرام 25% + التخزين 25%
     * (تُعاد موازنة الأوزان على العناصر المعروفة فقط).
     * يشترط معرفة عنصرين على الأقل، وإلا التصنيف «غير مصنف» بدل التخمين.
     * الحدود: >= 70 حديث، >= 45 متوسط، أقل من ذلك قديم.
     *
     * المعالج:
     * - Intel Core i3/i5/i7/i9: الجيل من رقم الموديل (3770=3، 10400=10، 14900=14)
     *   جيل >=12: 90، 10-11: 80، 8-9: 65، 6-7: 50، 4-5: 35، <=3: 20
     *   تعديل الفئة: i7/i9 +5، i3 -5. بدون رقم موديل = غير معروف.
     * - Core Ultra (2023+): 95. Xeon Scalable/W الحديث: 65، v3/v4: 45، الأقدم: 25.
     * - AMD Ryzen: سلسلة 7000+: 90، 5000-6000: 80، 3000-4000: 65، 1000-2000: 50.
     * - Celeron/Pentium/Atom/Athlon/AMD A-series/FX: 10-20 (قديم).
     * - Apple M1-M4: 95.
     * الرام: >=32GB: 100، >=16: 90، >=12: 75، >=8: 60، >=6: 45، >=4: 25، أقل: 10.
     * التخزين: NVMe: 95، SSD: 85، SSHD/eMMC/UFS: 50، HDD: 20
     *   (عند تعدد الأقراص يؤخذ الأفضل؛ SSD >=512GB +5، <=120GB -10).
     *   سعة بدون نوع = غير معروف.
     */
    public const TIERS = ['modern', 'mid', 'old', 'unknown'];

    private static function cpuScore(string $cpu): ?int
    {
        $v = self::cleanSpecValue($cpu);
        if ($v === '') {
            return null;
        }
        $lower = mb_strtolower($v);

        if (preg_match('/\b(celeron|pentium|atom)\b/', $lower)) {
            return 10;
        }
        if (preg_match('/\bathlon\b/', $lower) || preg_match('/\bamd\s+a(4|6|8|10|12)\b/', $lower)
            || preg_match('/\bfx[-\s]?\d{4}\b/', $lower)) {
            return 15;
        }
        if (preg_match('/\bapple\s+m[1-4]\b/', $lower) || preg_match('/^m[1-4](\s+(pro|max|ultra))?$/', $lower)) {
            return 95;
        }
        if (preg_match('/\bcore\s+ultra\s*[3579]?\b/', $lower)) {
            return 95;
        }
        // Intel Core i3/i5/i7/i9 برقم موديل يحدد الجيل
        if (preg_match('/\bi([3579])\s*[- ]?\s*(\d{4,5})([a-z]{0,2}\d?)?\b/i', $v, $m)) {
            $model = $m[2];
            // 14900=14، 10400=10، وموديلات لابتوب 4 أرقام: 1135G7=11، 1235U=12، 1360P=13
            $two = (int)substr($model, 0, 2);
            $gen = (strlen($model) >= 5 || ($two >= 10 && $two <= 14))
                ? $two
                : (int)substr($model, 0, 1);
            $score = $gen >= 12 ? 90 : ($gen >= 10 ? 80 : ($gen >= 8 ? 65
                : ($gen >= 6 ? 50 : ($gen >= 4 ? 35 : 20))));
            $class = (int)$m[1];
            if ($class >= 7) {
                $score += 5;
            } elseif ($class === 3) {
                $score -= 5;
            }
            return max(0, min(100, $score));
        }
        if (preg_match('/\bxeon\b/', $lower)) {
            if (preg_match('/\b(gold|silver|bronze|platinum)\b/', $lower)
                || preg_match('/\bw[-\s]?[23]\d{3}\b/', $lower)
                || preg_match('/\bv[56]\b/', $lower)) {
                return 65;
            }
            if (preg_match('/\bv[34]\b/', $lower)) {
                return 45;
            }
            if (preg_match('/\be[357][-\s]?\d{4}\b/', $lower) || preg_match('/\bv[12]\b/', $lower)) {
                return 25;
            }
            return null; // Xeon بدون موديل: لا نخمن
        }
        if (preg_match('/\bryzen\s*([3579])\s*(?:pro\s*)?(\d{4})/i', $v, $m)) {
            $series = (int)$m[2];
            $score = $series >= 7000 ? 90 : ($series >= 5000 ? 80
                : ($series >= 3000 ? 65 : 50));
            if ((int)$m[1] >= 7) {
                $score += 5;
            } elseif ((int)$m[1] === 3) {
                $score -= 5;
            }
            return max(0, min(100, $score));
        }
        if (preg_match('/\bepyc\b/', $lower)) {
            return 70;
        }
        return null;
    }

    private static function ramScore(string $ram): ?int
    {
        $v = self::cleanSpecValue($ram);
        if ($v === '') {
            return null;
        }
        $gb = null;
        if (preg_match('/(\d+)\s*[x×]\s*(\d+(?:\.\d+)?)\s*(GB|G|MB|M)?\b/iu', $v, $m)) {
            $gb = (int)$m[1] * (float)$m[2];
            if (in_array(strtoupper($m[3] ?? 'GB'), ['M', 'MB'], true)) {
                $gb /= 1024;
            }
        } elseif (preg_match('/(\d+(?:\.\d+)?)\s*(GB|G|MB|M)\b/i', $v, $m)
            || preg_match('/^(\d+(?:\.\d+)?)$/', $v, $m)) {
            $gb = (float)$m[1];
            if (in_array(strtoupper($m[2] ?? 'GB'), ['M', 'MB'], true)) {
                $gb /= 1024;
            }
        }
        if ($gb === null || $gb <= 0) {
            return null;
        }
        return $gb >= 32 ? 100 : ($gb >= 16 ? 90 : ($gb >= 12 ? 75
            : ($gb >= 8 ? 60 : ($gb >= 6 ? 45 : ($gb >= 4 ? 25 : 10)))));
    }

    private static function storageScore(string $storage): ?int
    {
        $v = self::cleanSpecValue($storage);
        if ($v === '') {
            return null;
        }
        $best = null;
        foreach (preg_split('/\s*\+\s*/u', $v) ?: [$v] as $part) {
            $score = null;
            if (preg_match('/\bnvme\b/i', $part)) {
                $score = 95;
            } elseif (preg_match('/\bssd\b/i', $part)) {
                $score = 85;
            } elseif (preg_match('/\b(sshd|emmc|ufs)\b/i', $part)) {
                $score = 50;
            } elseif (preg_match('/\bhdd\b/i', $part)) {
                $score = 20;
            }
            if ($score === null) {
                continue; // سعة بدون نوع: لا نخمن
            }
            if ($score >= 85 && preg_match('/(\d+(?:\.\d+)?)\s*(TB|T|GB|G)\b/i', $part, $m)) {
                $gb = (float)$m[1] * (in_array(strtoupper($m[2]), ['T', 'TB'], true) ? 1024 : 1);
                if ($gb >= 512) {
                    $score = min(100, $score + 5);
                } elseif ($gb <= 120) {
                    $score -= 10;
                }
            }
            $best = $best === null ? $score : max($best, $score);
        }
        return $best;
    }

    /**
     * تصنيف بطاقة/جهاز/مجموعة من cpu+ram+storage.
     * يقبل كائناً أو مصفوفة. يعيد tier وscore ودرجات العناصر (null = غير معروف).
     */
    public static function tierFor($spec): array
    {
        $get = fn(string $f): string => is_array($spec)
            ? (string)($spec[$f] ?? '')
            : (string)($spec->$f ?? '');
        $parts = [
            'cpu'     => ['score' => self::cpuScore($get('cpu')), 'weight' => 0.50],
            'ram'     => ['score' => self::ramScore($get('ram')), 'weight' => 0.25],
            'storage' => ['score' => self::storageScore($get('storage')), 'weight' => 0.25],
        ];
        $known = array_filter($parts, fn($p) => $p['score'] !== null);
        $out = [
            'tier'    => 'unknown',
            'score'   => null,
            'cpu'     => $parts['cpu']['score'],
            'ram'     => $parts['ram']['score'],
            'storage' => $parts['storage']['score'],
        ];
        if (count($known) < 2) {
            return $out;
        }
        $weightSum = array_sum(array_column($known, 'weight'));
        $score = 0.0;
        foreach ($known as $p) {
            $score += $p['score'] * $p['weight'] / $weightSum;
        }
        $out['score'] = (int)round($score);
        $out['tier'] = $score >= 70 ? 'modern' : ($score >= 45 ? 'mid' : 'old');
        return $out;
    }

    /** توزيع التصنيفات: عدد البطاقات وأجهزة المعامل لكل تصنيف */
    public static function tierSummary(array $specs): array
    {
        $summary = [];
        foreach (self::TIERS as $tier) {
            $summary[$tier] = ['cards' => 0, 'devices' => 0];
        }
        foreach ($specs as $sp) {
            $tier = self::tierFor($sp)['tier'];
            $summary[$tier]['cards']++;
            $summary[$tier]['devices'] += (int)(is_array($sp)
                ? ($sp['devices_count'] ?? 0)
                : ($sp->devices_count ?? 0));
        }
        return $summary;
    }

    /** شارة التصنيف جاهزة للعرض (تستخدم ترجمات specs_tier_*) */
    public static function tierBadgeHtml($spec): string
    {
        $info = self::tierFor($spec);
        $meta = [
            'modern'  => ['cls' => 'ok',     'icon' => 'bi-lightning-charge'],
            'mid'     => ['cls' => 'warn',   'icon' => 'bi-speedometer2'],
            'old'     => ['cls' => 'danger', 'icon' => 'bi-hourglass-split'],
            'unknown' => ['cls' => 'muted',  'icon' => 'bi-question-circle'],
        ][$info['tier']];
        $fallback = ['modern' => 'حديث', 'mid' => 'متوسط', 'old' => 'قديم', 'unknown' => 'قوة غير معروفة'];
        $label = function_exists('t') ? t('specs_tier_' . $info['tier']) : $fallback[$info['tier']];
        $title = '';
        if ($info['score'] !== null) {
            $titleText = function_exists('t')
                ? t('specs_tier_score', ['score' => $info['score']])
                : ('درجة القوة: ' . $info['score'] . '/100');
            $title = ' title="' . htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') . '"';
        }
        return '<span class="badgex ' . $meta['cls'] . '"' . $title . '>'
            . '<i class="bi ' . $meta['icon'] . '"></i> '
            . htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') . '</span>';
    }
}
