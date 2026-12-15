<?php

/**
 * التقارير الرسمية (خطابات الإنجاز): تنزيل برامج / تطوير أنظمة أجهزة /
 * تطوير قطع أجهزة / مخصص، مع صور توثيقية مرفقة.
 * الجداول تُنشأ تلقائياً عند أول استخدام (نفس نمط Lab).
 */
class OfficialReport
{
    private $db;
    private static bool $schemaChecked = false;

    public const TYPES = ['software', 'systems', 'parts', 'custom'];

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTables();
    }

    public function ensureTables(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `official_reports` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `type` VARCHAR(32) NOT NULL DEFAULT 'custom',
                `subject` VARCHAR(255) NOT NULL DEFAULT '',
                `semester` VARCHAR(120) NOT NULL DEFAULT '',
                `date_from` DATE NULL,
                `date_to` DATE NULL,
                `campuses` TEXT NULL,
                `labs` TEXT NULL,
                `selected_labs` TEXT NULL,
                `org_line` VARCHAR(190) NOT NULL DEFAULT '',
                `body` TEXT NULL,
                `team` TEXT NULL,
                `created_by` INT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_official_type` (`type`),
                KEY `idx_official_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `official_report_photos` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `report_id` INT UNSIGNED NOT NULL,
                `file_path` VARCHAR(255) NOT NULL DEFAULT '',
                `caption` VARCHAR(255) NOT NULL DEFAULT '',
                `sort_order` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_official_photo_report` (`report_id`),
                KEY `idx_official_photo_path` (`file_path`),
                CONSTRAINT `fk_official_photo_report` FOREIGN KEY (`report_id`)
                    REFERENCES `official_reports` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            // لقطة المعامل المختارة من المعامل المسجلة (للتقارير المنشأة قبلها يبقى NULL)
            $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE()
                                AND TABLE_NAME = 'official_reports'
                                AND COLUMN_NAME = 'selected_labs' LIMIT 1");
            if (!$this->db->single()) {
                $this->db->query("ALTER TABLE `official_reports` ADD COLUMN `selected_labs` TEXT NULL AFTER `labs`");
                $this->db->execute();
            }
        } catch (Throwable $e) {
            error_log('[OfficialReport::ensureTables] ' . $e->getMessage());
        }
    }

    /** نوع التقرير => مفتاح الترجمة */
    public static function types(): array
    {
        return [
            'software' => 'official_type_software',
            'systems'  => 'official_type_systems',
            'parts'    => 'official_type_parts',
            'custom'   => 'official_type_custom',
        ];
    }

    /**
     * نص خطاب رسمي جاهز حسب النوع (بدون التحية؛ صفحة الطباعة تضيفها).
     * العناصر النائبة {semester} {campuses} {labs} {date_from} {date_to}
     * تُستبدل من $vars إن وُجدت (نص أو مصفوفة)، وإلا تبقى فراغات مقروءة
     * بين قوسين مربعين ليكملها المستخدم يدوياً.
     */
    public static function templateBody(string $type, array $vars = []): string
    {
        $templates = [
            'software' => [
                'نفيد سعادتكم بأنه تم الانتهاء من تنزيل وتثبيت البرامج التعليمية والتطبيقية المطلوبة على أجهزة معامل {labs} بمقرات {campuses}، وذلك خلال {semester}، في الفترة من {date_from} إلى {date_to}.',
                'وقد شمل العمل حصر البرامج المطلوبة لكل معمل بالتنسيق مع الجهات المستفيدة، وتثبيتها على الأجهزة وتهيئتها للاستخدام، والتأكد من عملها بالشكل المطلوب، ومعالجة أي ملاحظات ظهرت أثناء التثبيت والتشغيل.',
                'ومرفق لكم صور توثيقية من المعامل بعد الانتهاء من أعمال تنزيل البرامج وتجهيز الأجهزة.',
                'شاكرين لكم حسن تعاونكم ودعمكم المستمر، ونسأل الله أن يبارك في الجهود المبذولة لخدمة العملية التعليمية.',
            ],
            'systems' => [
                'نفيد سعادتكم بأنه تم الانتهاء من تطوير أنظمة أجهزة معامل {labs} بمقرات {campuses}، وذلك خلال {semester}، في الفترة من {date_from} إلى {date_to}.',
                'وقد شمل العمل تحديث أنظمة التشغيل إلى أحدث الإصدارات المعتمدة، وتثبيت التحديثات الأمنية والتعريفات اللازمة، وضبط إعدادات الأجهزة بما يتوافق مع متطلبات التشغيل، والتأكد من جاهزية المعامل واستقرار عملها.',
                'ومرفق لكم صور توثيقية من المعامل بعد الانتهاء من أعمال تطوير الأنظمة.',
                'شاكرين لكم حسن تعاونكم ودعمكم المستمر، ونسأل الله أن يبارك في الجهود المبذولة لخدمة العملية التعليمية.',
            ],
            'parts' => [
                'نفيد سعادتكم بأنه تم الانتهاء من تطوير قطع أجهزة معامل {labs} بمقرات {campuses}، وذلك خلال {semester}، في الفترة من {date_from} إلى {date_to}.',
                'وقد شمل العمل ترقية واستبدال القطع اللازمة لرفع كفاءة الأجهزة، وفحصها بعد التركيب والتأكد من سلامة عملها، بما يسهم في تحسين أداء المعامل وإطالة عمرها التشغيلي وخدمة العملية التعليمية.',
                'ومرفق لكم صور توثيقية من المعامل بعد الانتهاء من أعمال تطوير القطع وتركيبها.',
                'شاكرين لكم حسن تعاونكم ودعمكم المستمر، ونسأل الله أن يبارك في الجهود المبذولة لخدمة العملية التعليمية.',
            ],
            'custom' => [
                'نفيد سعادتكم بأنه تم الانتهاء من الأعمال المنفذة في معامل {labs} بمقرات {campuses}، وذلك خلال {semester}، في الفترة من {date_from} إلى {date_to}.',
                'وقد تم تنفيذ الأعمال وفق الخطة المعتمدة، والتأكد من جاهزية المعامل والأجهزة للاستخدام بما يخدم العملية التعليمية.',
                'ومرفق لكم صور توثيقية من المعامل بعد الانتهاء من الأعمال.',
                'شاكرين لكم حسن تعاونكم ودعمكم المستمر، ونسأل الله أن يبارك في الجهود المبذولة لخدمة العملية التعليمية.',
            ],
        ];

        $body = implode("\n\n", $templates[$type] ?? $templates['custom']);

        $blanks = [
            'semester'  => '[الفصل الدراسي]',
            'campuses'  => '[المقرات]',
            'labs'      => '[المعامل]',
            'date_from' => '[تاريخ البداية]',
            'date_to'   => '[تاريخ النهاية]',
        ];
        $replace = [];
        foreach ($blanks as $key => $blank) {
            $value = $vars[$key] ?? null;
            if (is_array($value)) {
                $value = implode('، ', array_filter(array_map(
                    fn($v) => trim((string)$v),
                    $value
                ), fn($v) => $v !== ''));
            }
            $value = trim((string)($value ?? ''));
            $replace['{' . $key . '}'] = $value !== '' ? $value : $blank;
        }
        return strtr($body, $replace);
    }

    // ---------- التقارير ----------

    /**
     * قائمة التقارير مع عدد الصور واسم المنشئ.
     * الفلاتر: type / q (الموضوع أو النص أو الفصل) / date_from / date_to
     * (تاريخ التقرير نفسه، وعند غيابه يُستخدم تاريخ الإنشاء).
     */
    public function getAll(array $filters = []): array
    {
        $where = [];
        $params = [];

        $type = trim((string)($filters['type'] ?? ''));
        if ($type !== '' && in_array($type, self::TYPES, true)) {
            $where[] = 'r.type = :type';
            $params[':type'] = $type;
        }
        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $where[] = '(r.subject LIKE :q1 OR r.body LIKE :q2 OR r.semester LIKE :q3 OR r.labs LIKE :q4 OR r.selected_labs LIKE :q5)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }
        $dateFrom = self::normalizeDate($filters['date_from'] ?? null);
        if ($dateFrom !== null) {
            $where[] = 'COALESCE(r.date_from, DATE(r.created_at)) >= :date_from';
            $params[':date_from'] = $dateFrom;
        }
        $dateTo = self::normalizeDate($filters['date_to'] ?? null);
        if ($dateTo !== null) {
            $where[] = 'COALESCE(r.date_to, DATE(r.created_at)) <= :date_to';
            $params[':date_to'] = $dateTo;
        }

        $sql = "SELECT r.*,
                       u.name AS creator_name,
                       (SELECT COUNT(*) FROM official_report_photos p WHERE p.report_id = r.id) AS photo_count
                FROM official_reports r
                LEFT JOIN users u ON u.id = r.created_by"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY r.date_from DESC, r.id DESC';
        try {
            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            $rows = $this->db->resultSet() ?: [];
            foreach ($rows as $row) {
                self::decodeRow($row);
            }
            return $rows;
        } catch (Throwable $e) {
            error_log('[OfficialReport::getAll] ' . $e->getMessage());
            return [];
        }
    }

    public function getById(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }
        try {
            $this->db->query("SELECT r.*,
                                     u.name AS creator_name,
                                     (SELECT COUNT(*) FROM official_report_photos p WHERE p.report_id = r.id) AS photo_count
                              FROM official_reports r
                              LEFT JOIN users u ON u.id = r.created_by
                              WHERE r.id = :id LIMIT 1");
            $this->db->bind(':id', $id);
            $row = $this->db->single();
            if (!$row) {
                return null;
            }
            self::decodeRow($row);
            return $row;
        } catch (Throwable $e) {
            error_log('[OfficialReport::getById] ' . $e->getMessage());
            return null;
        }
    }

    public function create(array $data): int
    {
        try {
            $d = self::normalizeData($data);
            $this->db->query("INSERT INTO official_reports
                                (type, subject, semester, date_from, date_to, campuses, labs, selected_labs, org_line, body, team, created_by)
                              VALUES
                                (:type, :subject, :semester, :date_from, :date_to, :campuses, :labs, :selected_labs, :org_line, :body, :team, :created_by)");
            $this->bindData($d, true);
            $this->db->execute();
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log('[OfficialReport::create] ' . $e->getMessage());
            return 0;
        }
    }

    /** ملاحظة: created_by لا يتغير بالتعديل حتى يبقى المنشئ الأصلي موثقاً */
    public function update(int $id, array $data): bool
    {
        if ($id <= 0) {
            return false;
        }
        try {
            $d = self::normalizeData($data);
            $this->db->query("UPDATE official_reports SET
                                type = :type, subject = :subject, semester = :semester,
                                date_from = :date_from, date_to = :date_to,
                                campuses = :campuses, labs = :labs, selected_labs = :selected_labs, org_line = :org_line,
                                body = :body, team = :team
                              WHERE id = :id");
            $this->bindData($d, false);
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[OfficialReport::update] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * حذف التقرير (الصور تُحذف تلقائياً عبر ON DELETE CASCADE).
     * يرجع مسارات ملفات الصور التي كانت مرفقة ليحذفها المتحكم من القرص
     * (بعد التحقق من countPhotoPathRefs)، أو [] إن لم يوجد التقرير.
     */
    public function delete(int $id): array
    {
        if ($id <= 0) {
            return [];
        }
        try {
            $this->db->query('SELECT id FROM official_reports WHERE id = :id LIMIT 1');
            $this->db->bind(':id', $id);
            if (!$this->db->single()) {
                return [];
            }
            $paths = array_map(
                fn($p) => (string)$p->file_path,
                $this->getPhotos($id)
            );
            $this->db->query('DELETE FROM official_reports WHERE id = :id');
            $this->db->bind(':id', $id);
            if (!$this->db->execute()) {
                return [];
            }
            return $paths;
        } catch (Throwable $e) {
            error_log('[OfficialReport::delete] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * نسخ التقرير وصوره. صفوف الصور المنسوخة تشير إلى نفس file_path
     * (ملفات مشتركة)، لذا لا يُحذف أي ملف من القرص قبل التأكد أن
     * countPhotoPathRefs أصبح صفراً.
     */
    public function duplicate(int $id, int $userId): int
    {
        $source = $this->getById($id);
        if (!$source) {
            return 0;
        }
        $suffix = ' (نسخة)';
        $subject = mb_substr((string)$source->subject, 0, 255 - mb_strlen($suffix)) . $suffix;
        $newId = $this->create([
            'type'       => (string)$source->type,
            'subject'    => $subject,
            'semester'   => (string)$source->semester,
            'date_from'  => $source->date_from,
            'date_to'    => $source->date_to,
            'campuses'   => $source->campuses_list,
            'labs'       => (string)($source->labs ?? ''),
            'selected_labs' => $source->selected_labs_list ?? [],
            'org_line'   => (string)$source->org_line,
            'body'       => (string)($source->body ?? ''),
            'team'       => $source->team_list,
            'created_by' => $userId,
        ]);
        if ($newId <= 0) {
            return 0;
        }
        foreach ($this->getPhotos($id) as $photo) {
            $this->addPhoto($newId, (string)$photo->file_path, (string)$photo->caption, (int)$photo->sort_order);
        }
        return $newId;
    }

    // ---------- الصور ----------

    public function getPhotos(int $reportId): array
    {
        if ($reportId <= 0) {
            return [];
        }
        try {
            $this->db->query('SELECT * FROM official_report_photos
                              WHERE report_id = :report_id
                              ORDER BY sort_order ASC, id ASC');
            $this->db->bind(':report_id', $reportId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[OfficialReport::getPhotos] ' . $e->getMessage());
            return [];
        }
    }

    public function addPhoto(int $reportId, string $path, string $caption, int $sort): int
    {
        if ($reportId <= 0 || trim($path) === '') {
            return 0;
        }
        try {
            $this->db->query('INSERT INTO official_report_photos (report_id, file_path, caption, sort_order)
                              VALUES (:report_id, :file_path, :caption, :sort_order)');
            $this->db->bind(':report_id', $reportId);
            $this->db->bind(':file_path', mb_substr(trim($path), 0, 255));
            $this->db->bind(':caption', mb_substr(trim($caption), 0, 255));
            $this->db->bind(':sort_order', $sort);
            $this->db->execute();
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log('[OfficialReport::addPhoto] ' . $e->getMessage());
            return 0;
        }
    }

    public function getPhoto(int $photoId): ?object
    {
        if ($photoId <= 0) {
            return null;
        }
        try {
            $this->db->query('SELECT * FROM official_report_photos WHERE id = :id LIMIT 1');
            $this->db->bind(':id', $photoId);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            error_log('[OfficialReport::getPhoto] ' . $e->getMessage());
            return null;
        }
    }

    /** يحذف الصورة ويرجع صفها المحذوف (لمعرفة file_path)، أو null إن لم توجد */
    public function deletePhoto(int $photoId): ?object
    {
        $photo = $this->getPhoto($photoId);
        if (!$photo) {
            return null;
        }
        try {
            $this->db->query('DELETE FROM official_report_photos WHERE id = :id');
            $this->db->bind(':id', $photoId);
            return $this->db->execute() ? $photo : null;
        } catch (Throwable $e) {
            error_log('[OfficialReport::deletePhoto] ' . $e->getMessage());
            return null;
        }
    }

    public function updatePhoto(int $photoId, string $caption, int $sort): bool
    {
        if ($photoId <= 0) {
            return false;
        }
        try {
            $this->db->query('UPDATE official_report_photos
                              SET caption = :caption, sort_order = :sort_order
                              WHERE id = :id');
            $this->db->bind(':caption', mb_substr(trim($caption), 0, 255));
            $this->db->bind(':sort_order', $sort);
            $this->db->bind(':id', $photoId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[OfficialReport::updatePhoto] ' . $e->getMessage());
            return false;
        }
    }

    /** كم صف صورة يشير لهذا الملف؟ (للحذف الآمن للملفات المشتركة بعد النسخ) */
    public function countPhotoPathRefs(string $path): int
    {
        if (trim($path) === '') {
            return 0;
        }
        try {
            $this->db->query('SELECT COUNT(*) AS cnt FROM official_report_photos WHERE file_path = :path');
            $this->db->bind(':path', $path);
            return (int)($this->db->single()->cnt ?? 0);
        } catch (Throwable $e) {
            error_log('[OfficialReport::countPhotoPathRefs] ' . $e->getMessage());
            // عند الشك أعد قيمة موجبة حتى لا يُحذف ملف ما زال مستخدماً
            return 1;
        }
    }

    // ---------- مساعدات داخلية ----------

    /** فك JSON المقرات والفريق إلى campuses_list / team_list مع إبقاء الخام */
    private static function decodeRow(object $row): void
    {
        $row->campuses_list = self::decodeList($row->campuses ?? null);
        $row->team_list = self::decodeList($row->team ?? null);
        $row->selected_labs_list = self::normalizeSelectedLabs($row->selected_labs ?? null);
        if (isset($row->photo_count)) {
            $row->photo_count = (int)$row->photo_count;
        }
    }

    private static function decodeList($raw): array
    {
        if (is_array($raw)) {
            return self::normalizeList($raw);
        }
        $raw = trim((string)($raw ?? ''));
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return self::normalizeList($decoded);
        }
        return [$raw];
    }

    /** قائمة نصوص نظيفة من مصفوفة أو نص (JSON أو مفصول بأسطر/فواصل) */
    private static function normalizeList($value): array
    {
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return [];
            }
            $decoded = json_decode($value, true);
            $value = is_array($decoded)
                ? $decoded
                : (preg_split('/[\r\n,،]+/u', $value) ?: []);
        }
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            $item = trim((string)$item);
            if ($item !== '' && !in_array($item, $out, true)) {
                $out[] = $item;
            }
        }
        return $out;
    }

    /**
     * لقطة المعامل المختارة: [{id, name, campus, devices_total}, ...]
     * تُحفظ كما كانت وقت إنشاء/تعديل التقرير حتى لو تغير اسم المعمل لاحقاً.
     * يقبل مصفوفة عناصر أو JSON، ويتجاهل أي عنصر بلا اسم.
     */
    public static function normalizeSelectedLabs($value): array
    {
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return [];
            }
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($value as $item) {
            $item = is_object($item) ? (array)$item : $item;
            if (!is_array($item)) {
                continue;
            }
            $id = (int)($item['id'] ?? 0);
            $name = mb_substr(trim((string)($item['name'] ?? '')), 0, 190);
            $campus = mb_substr(trim((string)($item['campus'] ?? '')), 0, 190);
            if ($name === '') {
                continue;
            }
            $key = $id > 0 ? 'id:' . $id : 'name:' . $campus . '|' . $name;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = [
                'id' => $id,
                'name' => $name,
                'campus' => $campus,
                'devices_total' => max(0, (int)($item['devices_total'] ?? $item['device_count'] ?? 0)),
            ];
            if (count($out) >= 500) {
                break;
            }
        }
        return $out;
    }

    /** تجميع لقطة المعامل حسب المقر مع الحفاظ على ترتيب ظهور المقرات */
    public static function groupSelectedLabs($value): array
    {
        $groups = [];
        foreach (self::normalizeSelectedLabs($value) as $lab) {
            $groups[$lab['campus']][] = $lab;
        }
        return $groups;
    }

    /** صياغة المعامل المختارة كنص لعنصر {labs} في قالب الخطاب */
    public static function formatSelectedLabs($value): string
    {
        $parts = [];
        foreach (self::groupSelectedLabs($value) as $campus => $labs) {
            $names = implode('، ', array_map(fn($lab) => $lab['name'], $labs));
            $parts[] = $campus !== '' ? $campus . ': ' . $names : $names;
        }
        return implode('؛ ', $parts);
    }

    /** تاريخ Y-m-d صالح أو null (الفارغ وغير الصالح يصبح null) */
    private static function normalizeDate($value): ?string
    {
        $value = trim((string)($value ?? ''));
        if ($value === '') {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if (!$dt || $dt->format('Y-m-d') !== $value) {
            return null;
        }
        return $value;
    }

    private static function normalizeData(array $data): array
    {
        $type = trim((string)($data['type'] ?? ''));
        $labs = $data['labs'] ?? '';
        if (is_array($labs)) {
            $labs = implode('، ', self::normalizeList($labs));
        }
        $createdBy = (int)($data['created_by'] ?? 0);
        return [
            'type'       => in_array($type, self::TYPES, true) ? $type : 'custom',
            'subject'    => mb_substr(trim((string)($data['subject'] ?? '')), 0, 255),
            'semester'   => mb_substr(trim((string)($data['semester'] ?? '')), 0, 120),
            'date_from'  => self::normalizeDate($data['date_from'] ?? null),
            'date_to'    => self::normalizeDate($data['date_to'] ?? null),
            'campuses'   => json_encode(self::normalizeList($data['campuses'] ?? []), JSON_UNESCAPED_UNICODE) ?: '[]',
            'labs'       => trim((string)$labs),
            'selected_labs' => json_encode(self::normalizeSelectedLabs($data['selected_labs'] ?? []), JSON_UNESCAPED_UNICODE) ?: '[]',
            'org_line'   => mb_substr(trim((string)($data['org_line'] ?? '')), 0, 190),
            'body'       => trim((string)($data['body'] ?? '')),
            'team'       => json_encode(self::normalizeList($data['team'] ?? []), JSON_UNESCAPED_UNICODE) ?: '[]',
            'created_by' => $createdBy > 0 ? $createdBy : null,
        ];
    }

    private function bindData(array $d, bool $withCreator): void
    {
        foreach (['type', 'subject', 'semester', 'date_from', 'date_to',
                  'campuses', 'labs', 'selected_labs', 'org_line', 'body', 'team'] as $field) {
            $this->db->bind(':' . $field, $d[$field]);
        }
        if ($withCreator) {
            $this->db->bind(':created_by', $d['created_by']);
        }
    }
}
