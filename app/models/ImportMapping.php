<?php

/**
 * ربط استيراد محفوظ: ملف حصر/قاعات بنفس النمط يرجع لمقره ومبناه
 * ونوعه الافتراضي بدون ما نخمّن كل مرة. المفتاح نمط اسم ملف
 * محدد (ASFAN_BLD*.XLSX) أو بادئة أكواد غالبة جداً (code:F17)،
 * وداخله مجموعة لكل مبنى أصلي بالملف، فملف مبانٍ كثيرة ما يخلط
 * مبانيه. الربط خاص بصاحبه (created_by): ما ينطبق على استيراد
 * مستخدم ثانٍ ولا يقدر يمسحه أو يدهسه، واستخدامه بالمعاينة/الحفظ
 * يمر بعدها بصلاحيات الاستيراد ونطاق مواقع المستخدم عند المتحكم.
 */
class ImportMapping
{
    private $db;
    private static bool $schemaChecked = false;

    public const ACTIONS = ['skip', 'lab', 'classroom', 'warehouse', 'office'];

    public function __construct()
    {
        $this->db = new Database();
        // بلا DDL عند القراءة: CREATE TABLE بكل معاينة قد ينتظر
        // قفل بيانات وصفية ويعلّق التحميل. الجدول ينشأ عند أول
        // حفظ ربط بس، والقراءة قبلها ترجع فارغة بهدوء.
    }

    public function ensureTables(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `import_mappings` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `pattern_key` VARCHAR(190) NOT NULL,
                `group_key` VARCHAR(190) NOT NULL DEFAULT '',
                `campus` VARCHAR(190) NOT NULL DEFAULT '',
                `building` VARCHAR(190) NOT NULL DEFAULT '',
                `default_action` VARCHAR(20) NOT NULL DEFAULT '',
                `created_by` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_import_mapping_pattern_group` (`pattern_key`, `group_key`, `created_by`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            // جدول قديم بمفتاح فريد عام (نمط+مجموعة): نوسّعه بصاحب
            // الربط حتى يقدر كل مستخدم يحفظ ربطه بدون ما يدهس ربط
            // غيره. الصفوف القديمة تبقى لصاحبها المسجل فيها.
            $this->db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.STATISTICS
                              WHERE TABLE_SCHEMA = DATABASE()
                                AND TABLE_NAME = 'import_mappings'
                                AND INDEX_NAME = 'uq_import_mapping_pattern_group'");
            $indexCols = array_map(
                static fn($r) => (string)$r->COLUMN_NAME,
                $this->db->resultSet() ?: []);
            if ($indexCols !== [] && !in_array('created_by', $indexCols, true)) {
                $this->db->query("ALTER TABLE `import_mappings`
                                  DROP INDEX `uq_import_mapping_pattern_group`,
                                  ADD UNIQUE KEY `uq_import_mapping_pattern_group`
                                      (`pattern_key`, `group_key`, `created_by`)");
                $this->db->execute();
            }
        } catch (Throwable $e) {
            error_log('[ImportMapping::ensureTables] ' . $e->getMessage());
        }
    }

    /**
     * نمط اسم ملف: الأرقام تصير * فـASFAN_BLD8 وBLD6 نفس النمط.
     * اسم عام (rooms.xlsx / sheet1.xlsx / 1.xlsx) ما يصير نمطاً:
     * كان بيربط أي ملف بنفس الاسم العام بربط ملف ثانٍ تماماً.
     * يرجع null لو الاسم مو محدد كفاية.
     */
    public static function filenamePattern(string $fileName): ?string
    {
        $base = trim(str_replace('\\', '/', $fileName));
        $base = basename($base);
        $stem = preg_replace('/\.[^.]+$/u', '', $base) ?? $base;
        $stem = preg_replace('/\s+/u', ' ', trim($stem)) ?? $stem;
        $stem = preg_replace('/\d+/u', '*', $stem) ?? $stem;
        $stemUpper = mb_strtoupper(trim($stem));
        // جوهر الاسم بلا أرقام/فواصل: به نقيس هل هو عام
        $core = preg_replace('/[\*\s\-_\.]+/u', '', $stemUpper) ?? '';
        $generic = ['SHEET', 'WORKSHEET', 'WORKBOOK', 'FILE', 'IMPORT',
            'DATA', 'ROOM', 'ROOMS', 'CLASSROOM', 'CLASSROOMS', 'PLACE',
            'PLACES', 'CENSUS', 'EXPORT', 'TEMPLATE', 'قاعات', 'قاعة',
            'حصر', 'استيراد', 'ملف', 'ورقة', 'بيانات', 'نموذج', 'أماكن'];
        if (mb_strlen($core) < 4 || in_array($core, $generic, true)
            || preg_match('/\p{L}/u', $core) !== 1) {
            return null;
        }
        return 'file:' . mb_substr($stemUpper, 0, 180);
    }

    /**
     * بادئة أكواد غالبة بصيغة F17-1059: ترجع code:F17 بس لو
     * بادئة وحدة مهيمنة فعلاً (80% على الأقل وخمسة أكواد)، فملف
     * مبانٍ كثيرة أكواده A3/A6/A8 ما ينربط كله ببادئة مبنى واحد،
     * وكم كود عابر ما يصنع نمطاً يعم على ملفات ثانية.
     */
    public static function codePrefixPattern(array $sheets): ?string
    {
        $counts = [];
        foreach ($sheets as $rows) {
            foreach ((array)$rows as $row) {
                foreach ((array)$row as $cellValue) {
                    if (preg_match('/^([A-Za-z]\d+)-/', trim((string)$cellValue), $m)) {
                        $prefix = strtoupper($m[1]);
                        $counts[$prefix] = ($counts[$prefix] ?? 0) + 1;
                    }
                }
            }
        }
        if ($counts === []) {
            return null;
        }
        arsort($counts);
        $top = (string)array_key_first($counts);
        $total = array_sum($counts);
        return $counts[$top] >= 5 && $counts[$top] * 5 >= $total * 4
            ? 'code:' . $top : null;
    }

    /**
     * مفاتيح بحث الربط مرتبة بالأولوية: نمط اسم الملف المحدد أولاً،
     * ثم بادئة الأكواد. ما فيه بصمة صيغة حصر عامة: ربط ملف واحد
     * ما يعم على كل ملفات الحصر. الحفظ يكون تحت أول نمط بس،
     * فما يتضاعف الربط على مفاتيح أوسع من ملفه.
     */
    public static function patternCandidates(
        string $fileName, array $sheets, bool $isCensus
    ): array {
        $patterns = [];
        $file = self::filenamePattern($fileName);
        if ($file !== null) {
            $patterns[] = $file;
        }
        $code = self::codePrefixPattern($sheets);
        if ($code !== null) {
            $patterns[] = $code;
        }
        if ($file !== null) {
            // نمط قديم كان يشمل الامتداد: للقراءة والمسح بس حتى
            // ما تضيع روابط محفوظة، والحفظ الجديد على النمط الأخص
            $legacyBase = basename(trim(str_replace('\\', '/', $fileName)));
            $legacyBase = preg_replace('/\s+/u', ' ', $legacyBase) ?? $legacyBase;
            $legacyBase = preg_replace('/\d+/u', '*', $legacyBase) ?? $legacyBase;
            $patterns[] = 'file:'
                . mb_substr(mb_strtoupper(trim($legacyBase)), 0, 180);
        }
        return array_values(array_unique($patterns));
    }

    /** مفتاح مجموعة داخل النمط: المبنى الأصلي كما قرأناه من الملف */
    public static function groupKey(string $campus, string $building): string
    {
        $key = trim($campus) . '|' . trim($building);
        return mb_substr($key === '|' ? '' : $key, 0, 190);
    }

    /** روابط أنماط مرشحة لصاحبها بس، مرتبة بأولوية النمط الممررة */
    public function findForPatterns(array $patterns, ?int $ownerId = null): array
    {
        $patterns = array_values(array_filter(array_map(
            static fn($p) => mb_substr(trim((string)$p), 0, 190), $patterns)));
        if ($patterns === [] || $ownerId === null || $ownerId <= 0) {
            return [];
        }
        try {
            $placeholders = [];
            foreach ($patterns as $i => $pattern) {
                $placeholders[] = ':p' . $i;
            }
            $this->db->query('SELECT * FROM import_mappings
                              WHERE created_by = :uid AND pattern_key IN ('
                . implode(',', $placeholders) . ') ORDER BY id ASC');
            $this->db->bind(':uid', $ownerId);
            foreach ($patterns as $i => $pattern) {
                $this->db->bind(':p' . $i, $pattern);
            }
            $rows = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[ImportMapping::findForPatterns] ' . $e->getMessage());
            return [];
        }
        $priority = array_flip($patterns);
        usort($rows, static fn($a, $b) =>
            (($priority[(string)$a->pattern_key] ?? 99)
                <=> ($priority[(string)$b->pattern_key] ?? 99))
            ?: ((int)$a->id <=> (int)$b->id));
        return $rows;
    }

    /**
     * حفظ/تحديث ربط مجموعة وحدة تحت نمط واحد لصاحبه. مجموعة بلا
     * هوية أصلية (مفتاح فارغ أو *) ما تنحفظ: كانت بتصير ربطاً
     * عاماً ينطبق على كل مجموعة بالملف.
     */
    public function saveMapping(
        string $patternKey, string $groupKey, string $campus,
        string $building, string $defaultAction, ?int $userId = null
    ): bool {
        $patternKey = mb_substr(trim($patternKey), 0, 190);
        $groupKey = mb_substr(trim($groupKey), 0, 190);
        if ($patternKey === '' || $patternKey === 'census:mach_name-code'
            || $groupKey === '' || $groupKey === '*'
            || $userId === null || $userId <= 0) {
            return false;
        }
        $defaultAction = in_array($defaultAction, self::ACTIONS, true)
            ? $defaultAction : '';
        $this->ensureTables();
        try {
            $this->db->query(
                'INSERT INTO import_mappings
                    (pattern_key, group_key, campus, building, default_action, created_by)
                 VALUES (:pattern, :grp, :campus, :building, :action, :uid)
                 ON DUPLICATE KEY UPDATE campus = VALUES(campus),
                    building = VALUES(building),
                    default_action = VALUES(default_action)');
            $this->db->bind(':pattern', $patternKey);
            $this->db->bind(':grp', $groupKey);
            $this->db->bind(':campus', mb_substr(trim($campus), 0, 190));
            $this->db->bind(':building', mb_substr(trim($building), 0, 190));
            $this->db->bind(':action', $defaultAction);
            $this->db->bind(':uid', $userId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[ImportMapping::saveMapping] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * حذف روابط صاحبها لأنماط ملف (زر مسح الربط المحفوظ بالمعاينة).
     * يرجع عدد المحذوف، أو -1 عند فشل الحذف حتى يفرّق المتحكم
     * بين «ما فيه ربط» و«فشل» ويرجع بالمعاملة كلها.
     */
    public function deleteForPatterns(array $patterns, ?int $ownerId = null): int
    {
        $patterns = array_values(array_filter(array_map(
            static fn($p) => mb_substr(trim((string)$p), 0, 190), $patterns)));
        if ($patterns === [] || $ownerId === null || $ownerId <= 0) {
            return 0;
        }
        $this->ensureTables();
        try {
            $placeholders = [];
            foreach ($patterns as $i => $pattern) {
                $placeholders[] = ':p' . $i;
            }
            $this->db->query('DELETE FROM import_mappings
                              WHERE created_by = :uid AND pattern_key IN ('
                . implode(',', $placeholders) . ')');
            $this->db->bind(':uid', $ownerId);
            foreach ($patterns as $i => $pattern) {
                $this->db->bind(':p' . $i, $pattern);
            }
            $this->db->execute();
            return (int)$this->db->rowCount();
        } catch (Throwable $e) {
            error_log('[ImportMapping::deleteForPatterns] ' . $e->getMessage());
            return -1;
        }
    }
}
