<?php

/**
 * ربط استيراد محفوظ: ملف حصر/قاعات بنفس النمط يرجع لمقره ومبناه
 * ونوعه الافتراضي بدون ما نخمّن كل مرة. المفتاح نمط اسم ملف
 * (ASFAN_BLD*.XLSX) أو بادئة أكواد غالبة (code:F17)، وداخله
 * مجموعة لكل مبنى أصلي بالملف، فملف مبانٍ كثيرة ما يخلط مبانيه.
 * الربط عام، بس استخدامه بالمعاينة/الحفظ يمر بصلاحية إنشاء
 * الاستيراد ونطاق مواقع المستخدم عند المتحكم.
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
                `created_by` INT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_import_mapping_pattern_group` (`pattern_key`, `group_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[ImportMapping::ensureTables] ' . $e->getMessage());
        }
    }

    /** نمط اسم ملف: الأرقام تصير * فـASFAN_BLD8 وBLD6 نفس النمط */
    public static function filenamePattern(string $fileName): string
    {
        $base = trim(str_replace('\\', '/', $fileName));
        $base = basename($base);
        $base = preg_replace('/\s+/u', ' ', $base) ?? $base;
        $base = preg_replace('/\d+/u', '*', $base) ?? $base;
        return 'file:' . mb_substr(mb_strtoupper(trim($base)), 0, 180);
    }

    /**
     * بادئة أكواد غالبة بصيغة F17-1059: ترجع code:F17 بس لو
     * بادئة وحدة غالبة فعلاً، فملف مبانٍ كثيرة أكواده A3/A6/A8
     * ما ينربط كله ببادئة مبنى واحد.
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
        return $counts[$top] >= 3 && $counts[$top] * 2 >= $total
            ? 'code:' . $top : null;
    }

    /**
     * مفاتيح بحث الربط مرتبة بالأولوية: بادئة الأكواد، ثم نمط
     * اسم الملف، ثم بصمة صيغة الحصر العامة آخر احتياط للقراءة
     * بس (ما نحفظ تحتها حتى ما يعم ربط ملف على كل ملفات الحصر).
     */
    public static function patternCandidates(
        string $fileName, array $sheets, bool $isCensus
    ): array {
        $patterns = [];
        $code = self::codePrefixPattern($sheets);
        if ($code !== null) {
            $patterns[] = $code;
        }
        $patterns[] = self::filenamePattern($fileName);
        if ($isCensus) {
            $patterns[] = 'census:mach_name-code';
        }
        return array_values(array_unique($patterns));
    }

    /** مفتاح مجموعة داخل النمط: المبنى الأصلي كما قرأناه من الملف */
    public static function groupKey(string $campus, string $building): string
    {
        $key = trim($campus) . '|' . trim($building);
        return mb_substr($key === '|' ? '' : $key, 0, 190);
    }

    /** كل روابط أنماط مرشحة، مرتبة بأولوية النمط الممررة */
    public function findForPatterns(array $patterns): array
    {
        $patterns = array_values(array_filter(array_map(
            static fn($p) => mb_substr(trim((string)$p), 0, 190), $patterns)));
        if ($patterns === []) {
            return [];
        }
        try {
            $placeholders = [];
            foreach ($patterns as $i => $pattern) {
                $placeholders[] = ':p' . $i;
            }
            $this->db->query('SELECT * FROM import_mappings WHERE pattern_key IN ('
                . implode(',', $placeholders) . ') ORDER BY id ASC');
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

    /** حفظ/تحديث ربط مجموعة وحدة تحت نمط واحد */
    public function saveMapping(
        string $patternKey, string $groupKey, string $campus,
        string $building, string $defaultAction, ?int $userId = null
    ): bool {
        $patternKey = mb_substr(trim($patternKey), 0, 190);
        if ($patternKey === '' || $patternKey === 'census:mach_name-code') {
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
                    default_action = VALUES(default_action),
                    created_by = VALUES(created_by)');
            $this->db->bind(':pattern', $patternKey);
            $this->db->bind(':grp', mb_substr(trim($groupKey), 0, 190));
            $this->db->bind(':campus', mb_substr(trim($campus), 0, 190));
            $this->db->bind(':building', mb_substr(trim($building), 0, 190));
            $this->db->bind(':action', $defaultAction);
            $this->db->bind(':uid', $userId !== null && $userId > 0 ? $userId : null);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[ImportMapping::saveMapping] ' . $e->getMessage());
            return false;
        }
    }

    /** حذف روابط أنماط ملف (زر مسح الربط المحفوظ بالمعاينة) */
    public function deleteForPatterns(array $patterns): int
    {
        $patterns = array_values(array_filter(array_map(
            static fn($p) => mb_substr(trim((string)$p), 0, 190), $patterns)));
        if ($patterns === []) {
            return 0;
        }
        $this->ensureTables();
        try {
            $placeholders = [];
            foreach ($patterns as $i => $pattern) {
                $placeholders[] = ':p' . $i;
            }
            $this->db->query('DELETE FROM import_mappings WHERE pattern_key IN ('
                . implode(',', $placeholders) . ')');
            foreach ($patterns as $i => $pattern) {
                $this->db->bind(':p' . $i, $pattern);
            }
            $this->db->execute();
            return (int)$this->db->rowCount();
        } catch (Throwable $e) {
            error_log('[ImportMapping::deleteForPatterns] ' . $e->getMessage());
            return 0;
        }
    }
}
