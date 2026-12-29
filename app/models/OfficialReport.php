<?php

/**
 * التقارير الرسمية (خطابات الإنجاز): تنزيل برامج / تطوير أنظمة أجهزة /
 * تطوير قطع أجهزة / بلاغات / مخصص، مع صور توثيقية مرفقة.
 * الجداول تُنشأ تلقائياً عند أول استخدام (نفس نمط Lab).
 */
class OfficialReport
{
    private $db;
    private static bool $schemaChecked = false;

    public const TYPES = ['software', 'systems', 'parts', 'tickets', 'exams', 'lab_inspection', 'custom'];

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
                `labs` MEDIUMTEXT NULL,
                `selected_labs` TEXT NULL,
                `selected_classrooms` TEXT NULL,
                `selected_warehouses_offices` TEXT NULL,
                `selected_tickets` MEDIUMTEXT NULL,
                `org_line` VARCHAR(190) NOT NULL DEFAULT '',
                `body` MEDIUMTEXT NULL,
                `team` TEXT NULL,
                `form_data` MEDIUMTEXT NULL,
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
                `source_ticket_attachment_id` INT UNSIGNED NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_official_photo_report` (`report_id`),
                KEY `idx_official_photo_path` (`file_path`),
                CONSTRAINT `fk_official_photo_report` FOREIGN KEY (`report_id`)
                    REFERENCES `official_reports` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            // أعمدة لاحقة للجداول القائمة: لقطة المعامل + لقطة التذاكر المنجزة
            // + مصدر الصورة المنسوخة من مرفق تذكرة (لمنع تكرار النسخ عند إعادة الحفظ)
            $laterColumns = [
                ['official_reports', 'selected_labs', "ALTER TABLE `official_reports` ADD COLUMN `selected_labs` TEXT NULL AFTER `labs`"],
                ['official_reports', 'selected_classrooms', "ALTER TABLE `official_reports` ADD COLUMN `selected_classrooms` TEXT NULL AFTER `selected_labs`"],
                ['official_reports', 'selected_warehouses_offices', "ALTER TABLE `official_reports` ADD COLUMN `selected_warehouses_offices` TEXT NULL AFTER `selected_classrooms`"],
                ['official_reports', 'form_data', "ALTER TABLE `official_reports` ADD COLUMN `form_data` MEDIUMTEXT NULL AFTER `team`"],
                ['official_reports', 'selected_tickets', "ALTER TABLE `official_reports` ADD COLUMN `selected_tickets` MEDIUMTEXT NULL AFTER `selected_labs`"],
                ['official_report_photos', 'source_ticket_attachment_id', "ALTER TABLE `official_report_photos` ADD COLUMN `source_ticket_attachment_id` INT UNSIGNED NULL AFTER `sort_order`"],
            ];
            // لقطة 500 بلاغ وتفاصيل عملها ولقطتا التوقيع (base64) تتجاوز TEXT (64KB)؛ وسّع
            // الأعمدة النصية الطويلة مرة وحدة للجداول القائمة
            foreach (['labs', 'selected_tickets', 'body', 'form_data'] as $wideColumn) {
                $this->db->query("SELECT COLUMN_TYPE AS column_type FROM INFORMATION_SCHEMA.COLUMNS
                                  WHERE TABLE_SCHEMA = DATABASE()
                                    AND TABLE_NAME = 'official_reports'
                                    AND COLUMN_NAME = :column LIMIT 1");
                $this->db->bind(':column', $wideColumn);
                $wideRow = $this->db->single();
                $wideType = mb_strtolower((string)($wideRow->column_type ?? ''));
                if ($wideType !== '' && strpos($wideType, 'mediumtext') === false
                    && strpos($wideType, 'longtext') === false) {
                    $this->db->query("ALTER TABLE `official_reports` MODIFY `{$wideColumn}` MEDIUMTEXT NULL");
                    $this->db->execute();
                }
            }
            foreach ($laterColumns as [$table, $column, $alterSql]) {
                $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                                  WHERE TABLE_SCHEMA = DATABASE()
                                    AND TABLE_NAME = :table
                                    AND COLUMN_NAME = :column LIMIT 1");
                $this->db->bind(':table', $table);
                $this->db->bind(':column', $column);
                if (!$this->db->single()) {
                    $this->db->query($alterSql);
                    $this->db->execute();
                }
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
            'tickets'  => 'official_type_tickets',
            'exams'    => 'official_type_exams',
            'lab_inspection' => 'official_type_lab_inspection',
            'custom'   => 'official_type_custom',
        ];
    }

    /**
     * نص خطاب رسمي جاهز حسب النوع (بدون التحية؛ صفحة الطباعة تضيفها).
     * المتن يشير إلى النطاق والفترة دون سرد الأماكن أو البلاغات؛
     * فهذه تظهر مرة واحدة في أقسامها المستقلة بالمعاينة والطباعة.
     */
    public static function templateBody(string $type, array $vars = []): string
    {
        $hasPeriod = false;
        foreach (['semester', 'date_from', 'date_to'] as $key) {
            $value = $vars[$key] ?? null;
            if (is_array($value)) {
                $value = implode('', array_map(fn($v) => trim((string)$v), $value));
            }
            if (trim((string)($value ?? '')) !== '') {
                $hasPeriod = true;
                break;
            }
        }
        $period = $hasPeriod ? 'خلال الفترة الموضحة أعلاه' : 'خلال [الفترة]';
        $closing = 'شاكرين لكم حسن تعاونكم ودعمكم المستمر، ونسأل الله أن يبارك في الجهود المبذولة لخدمة العملية التعليمية.';
        $templates = [
            'software' => [
                'نفيد سعادتكم بأنه تم الانتهاء من تنزيل وتثبيت البرامج التعليمية والتطبيقية المطلوبة على أجهزة الأماكن المشمولة بهذا التقرير، وذلك ' . $period . '.',
                'وقد شمل العمل حصر البرامج المطلوبة بالتنسيق مع الجهات المستفيدة، وتثبيتها على الأجهزة وتهيئتها للاستخدام، والتأكد من عملها بالشكل المطلوب، ومعالجة أي ملاحظات ظهرت أثناء التثبيت والتشغيل.',
                'ومرفق لكم الصور التوثيقية المرتبطة بهذا التقرير.',
                $closing,
            ],
            'systems' => [
                'نفيد سعادتكم بأنه تم الانتهاء من تطوير أنظمة أجهزة الأماكن المشمولة بهذا التقرير، وذلك ' . $period . '.',
                'وقد شمل العمل تحديث أنظمة التشغيل إلى أحدث الإصدارات المعتمدة، وتثبيت التحديثات الأمنية والتعريفات اللازمة، وضبط إعدادات الأجهزة بما يتوافق مع متطلبات التشغيل، والتأكد من جاهزية الأماكن واستقرار عملها.',
                'ومرفق لكم الصور التوثيقية المرتبطة بهذا التقرير.',
                $closing,
            ],
            'parts' => [
                'نفيد سعادتكم بأنه تم الانتهاء من تطوير قطع أجهزة الأماكن المشمولة بهذا التقرير، وذلك ' . $period . '.',
                'وقد شمل العمل ترقية واستبدال القطع اللازمة لرفع كفاءة الأجهزة، وفحصها بعد التركيب والتأكد من سلامة عملها، بما يسهم في تحسين الأداء وإطالة العمر التشغيلي وخدمة العملية التعليمية.',
                'ومرفق لكم الصور التوثيقية المرتبطة بهذا التقرير.',
                $closing,
            ],
            'tickets' => [
                'نرفع إلى سعادتكم تقرير البلاغات المشمولة بهذا التقرير، وذلك ' . $period . '.',
                'وتوضح قائمة البلاغات حالة كل بلاغ والمكان المرتبط به والمسؤول عنه، بما يتيح متابعة ما تم إنجازه وما لا يزال قيد المعالجة.',
                'ومرفق لكم الصور التوثيقية المرتبطة بهذا التقرير.',
                $closing,
            ],
            'exams' => [
                'نفيد سعادتكم بأنه تمت متابعة سير الاختبارات في المكان المشمول بهذا التقرير، وذلك ' . $period . '.',
                'وقد تم التعامل مع الملاحظات التقنية التي ظهرت أثناء الاختبار ومعالجتها بما يضمن استمرار الاختبار دون انقطاع.',
                'ومرفق لكم الصور الداعمة المرتبطة بهذا التقرير.',
                $closing,
            ],
            'lab_inspection' => [
                'يهديكم فريق الدعم الفني في وحدة الفصول الدراسية أطيب تحياته وتقديره،',
                'نفيدكم بأنه بعد فحص أجهزة الحاسب الآلي في المعمل المشمول بهذا التقرير، تبين لنا ما هو موضح في نتائج الفحص أدناه.',
                'والله ولي التوفيق.',
            ],
            'custom' => [
                'نفيد سعادتكم بأنه تم الانتهاء من الأعمال المنفذة في الأماكن المشمولة بهذا التقرير، وذلك ' . $period . '.',
                'وقد تم تنفيذ الأعمال وفق الخطة المعتمدة، والتأكد من جاهزية الأماكن والأجهزة للاستخدام بما يخدم العملية التعليمية.',
                'ومرفق لكم الصور التوثيقية المرتبطة بهذا التقرير.',
                $closing,
            ],
        ];

        return implode("\n\n", $templates[$type] ?? $templates['custom']);
    }

    /** مفتاح مقارنة نصي: أرقام موحدة وبدون تشكيل أو علامات ترقيم */
    public static function reportTextKey(string $value): string
    {
        $value = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            'ـ' => '',
        ]);
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $value) ?? $value;
        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($value)) ?? $value;
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    /** جوهر اسم المكان للمقارنة بين سجلات مكررة بأنواع مختلفة */
    private static function reportPlaceCoreKey(string $name, string $building = ''): string
    {
        $name = trim($name);
        if ($building !== '') {
            $name = preg_replace('/^' . preg_quote($building, '/') . '\s*[-–—:]\s*/u', '', $name) ?? $name;
        }
        // اسم معمل قد يحمل المبنى داخله: «مبنى 8 - معمل 1»
        $name = preg_replace('/^مبنى\s+[^\-–—:]+\s*[-–—:]\s*/u', '', $name) ?? $name;
        $name = preg_replace('/^(?:معمل|قاعة|مكتب|مستودع|lab|classroom|office|warehouse)\s*(?:رقم\s*)?/iu', '', $name) ?? $name;
        return self::reportTextKey($name);
    }

    private static function reportPlaceBuildingKey(string $name, string $building = ''): string
    {
        if (trim($building) !== '') {
            return self::reportTextKey($building);
        }
        if (preg_match('/^(مبنى\s+[^\-–—:]+)\s*[-–—:]/u', trim($name), $m)) {
            return self::reportTextKey($m[1]);
        }
        return '';
    }

    /**
     * فصل المبنى عن اسم المعمل للعرض: اسم مخزن مثل «مبنى 8 - معمل 1»
     * مع خانة مبنى فاضية يصير مبنى=«مبنى 8» ومعمل=«معمل 1»، ولو المبنى
     * موجود أصلاً لا يتكرر داخل اسم المعمل. بدون تغيير بيانات مخزنة.
     * @return array{0:string,1:string} [building, lab]
     */
    public static function splitBuildingLab(string $building, string $lab): array
    {
        $building = trim($building);
        $lab = trim(preg_replace('/\s+/u', ' ', $lab) ?? $lab);
        if ($lab === '') {
            return [$building, $lab];
        }
        if (class_exists('Classroom')) {
            return Classroom::normalizeIdentity($building, $lab);
        }
        if (class_exists('Location')) {
            [$prefixBuilding, $cleanLab] = Location::parseBuildingPrefix($lab);
            if ($prefixBuilding !== '' && ($building === ''
                || Location::buildingNamesMatch($prefixBuilding, $building))) {
                return [$prefixBuilding, $cleanLab];
            }
        }
        return [$building, $lab];
    }

    /**
     * قسم أماكن واحد للمعاينة والطباعة: معامل وقاعات ومستودعات ومكاتب
     * مجمعة بالمقر، وكل مكان فعلي مرة واحدة حتى لو تكرر بسجلين أو نوعين.
     * @return array<string,array<int,array{label:string,meta:string,campus:string,building:string,name:string,type:string}>>
     */
    public static function combinedSelectedPlaces($labs, $classrooms, $places): array
    {
        $items = [];
        $seen = [];
        $add = function (array $item) use (&$items, &$seen): void {
            $family = in_array($item['type'], ['lab', 'classroom'], true) ? 'learning' : $item['type'];
            $key = self::reportTextKey($item['campus']) . '|' . $family . '|'
                . self::reportPlaceBuildingKey($item['name'], $item['building']) . '|'
                . self::reportPlaceCoreKey($item['name'], $item['building']);
            if (isset($seen[$key])) {
                $idx = $seen[$key];
                if ($items[$idx]['meta'] === '' && $item['meta'] !== '') {
                    $items[$idx]['meta'] = $item['meta'];
                } elseif ($item['meta'] !== '' && strpos($items[$idx]['meta'], $item['meta']) === false) {
                    $items[$idx]['meta'] .= '، ' . $item['meta'];
                }
                return;
            }
            $seen[$key] = count($items);
            $items[] = $item;
        };

        foreach (self::normalizeSelectedLabs($labs) as $lab) {
            // اسم المعمل قد يحمل المبنى داخله («مبنى 8 - معمل 1»):
            // افصلهما حتى تظهر خانة المبنى لحالها والمعمل لحاله
            [$labBuilding, $labName] = self::splitBuildingLab('', $lab['name']);
            $add([
                'label' => $lab['name'],
                'meta' => $lab['devices_total'] > 0 ? $lab['devices_total'] . ' جهاز' : '',
                'campus' => $lab['campus'], 'building' => $labBuilding, 'name' => $labName, 'type' => 'lab',
            ]);
        }
        foreach (self::normalizeSelectedClassrooms($classrooms) as $room) {
            [$roomBuilding, $roomName] = self::splitBuildingLab($room['building'], $room['name']);
            $add([
                'label' => $roomBuilding !== '' ? $roomBuilding . ' - ' . $roomName : $roomName,
                'meta' => $room['capacity'] > 0 ? 'السعة ' . $room['capacity'] . ' طالب' : '',
                'campus' => $room['campus'], 'building' => $roomBuilding, 'name' => $roomName, 'type' => 'classroom',
            ]);
        }
        foreach (self::normalizeSelectedWarehousesOffices($places) as $place) {
            $typeLabel = $place['place_type'] === 'office' ? 'مكتب' : 'مستودع';
            [$placeBuilding, $placeName] = self::splitBuildingLab($place['building'], $place['name']);
            $add([
                'label' => ($placeBuilding !== '' ? $placeBuilding . ' - ' : '') . $placeName . ' (' . $typeLabel . ')',
                'meta' => '',
                'campus' => $place['campus'], 'building' => $placeBuilding, 'name' => $placeName, 'type' => $place['place_type'],
            ]);
        }

        $grouped = [];
        foreach ($items as $item) {
            $grouped[$item['campus']][] = $item;
        }
        return $grouped;
    }

    /**
     * تنظيف متن الخطاب وتفاصيل العمل من التكرار المولّد آلياً:
     * قوائم البلاغات والأماكن تظهر في أقسامها فقط، وتفاصيل العمل
     * تبقى للنص المختلف الذي كتبه المستخدم بنفسه.
     * @return array{0:string,1:string} [body, workDetails]
     */
    public static function cleanReportNarrative(
        string $body,
        string $workDetails,
        array $tickets,
        array $places = [],
        array $options = []
    ): array {
        $tickets = self::normalizeSelectedTickets($tickets);
        $subject = trim((string)($options['subject'] ?? ''));
        $hasMeta = !empty($options['has_meta']);
        $isTicketReport = $tickets !== [] && preg_match(
            '/^(?:تقرير\s+بلاغات|أعمال\s+منجزة\s+من\s+(?:التذاكر|بلاغات))/u',
            $subject
        ) === 1;

        $ticketSubjects = [];
        foreach ($tickets as $ticket) {
            $ticketSubjects[] = trim((string)$ticket['subject']);
            if (trim((string)$ticket['ticket_no']) !== '') {
                $ticketSubjects[] = trim((string)$ticket['ticket_no']) . ' ' . trim((string)$ticket['subject']);
            }
        }
        $placeNames = [];
        foreach ($places as $place) {
            $place = (array)$place;
            foreach (['label', 'name'] as $field) {
                $name = trim((string)($place[$field] ?? ''));
                if ($name !== '') {
                    $placeNames[] = $name;
                }
            }
            $building = trim((string)($place['building'] ?? ''));
            $name = trim((string)($place['name'] ?? ''));
            if ($building !== '' && $name !== '') {
                $placeNames[] = $building . ' - ' . $name;
            }
        }
        $placeNames = array_values(array_unique($placeNames));

        $isAutoHeading = function (string $line): bool {
            $line = trim($line, " \t\n\r\0\x0B:：");
            return preg_match('/^(?:وقد\s+)?(?:شملت|شمل)\s+(?:البلاغات(?:\s+المختارة)?|الأعمال\s+المنجزة\s+من\s+التذاكر|التقرير\s+البلاغات\s+التالية(?:\s+بحالاتها\s+الموضحة)?)\s*(?:ما\s+يلي)?$/u', $line) === 1
                || preg_match('/^(?:البلاغات\s+المشمولة\s+بالتقرير|أعمال\s+منجزة\s+من\s+التذاكر|المعامل\s+المشمولة|القاعات\s+المشمولة|المستودعات\s+والمكاتب\s+المشمولة|الأماكن\s+المشمولة|تفاصيل\s+العمل)$/u', $line) === 1;
        };
        $isAutoTicketLine = function (string $line) use ($ticketSubjects): bool {
            $line = trim(preg_replace('/^[-•*]\s*/u', '', trim($line)) ?? $line);
            foreach ($ticketSubjects as $ticketSubject) {
                if ($ticketSubject === '') {
                    continue;
                }
                if ($line === $ticketSubject) {
                    return true;
                }
                if (str_starts_with($line, $ticketSubject)) {
                    $rest = trim(substr($line, strlen($ticketSubject)));
                    if ($rest === '' || preg_match('/^(?:\(|—|–|-|:|\||الحالة\b|تاريخ\b)/u', $rest) === 1) {
                        return true;
                    }
                }
            }
            return false;
        };
        $isPlaceListLine = function (string $line) use ($placeNames): bool {
            if (count($placeNames) < 2) {
                return false;
            }
            $hits = 0;
            foreach ($placeNames as $placeName) {
                if ($placeName !== '' && mb_strpos($line, $placeName) !== false) {
                    $hits++;
                }
            }
            return $hits >= 2 && preg_match('/(?:^|[:：]\s*)[^.؟!]{0,30}(?:،|؛)/u', $line) === 1
                && mb_strlen($line) < 2000
                && preg_match('/^(?:[^.؟!]*[:：]\s*)?[^.؟!]+$/u', $line) === 1
                && (str_contains($line, '،') || str_contains($line, '؛'))
                && !preg_match('/^(?:نفيد|نرفع|وقد|شاكرين)/u', trim($line));
        };

        $transformParagraph = function (string $paragraph) use ($isTicketReport, $hasMeta, $places): string {
            $paragraph = trim($paragraph);
            if ($isTicketReport) {
                $sentences = preg_split('/(?<=[.؟!])\s+/u', $paragraph) ?: [$paragraph];
                $mapped = [];
                foreach ($sentences as $sentence) {
                    $sentence = trim($sentence);
                    if ($sentence === '') {
                        continue;
                    }
                    // عنوان قائمة البلاغات قد يلتصق بآخر جملة في الفقرة
                    $sentence = preg_replace(
                        '/\s*(?:وقد\s+)?(?:شملت|شمل)\s+(?:البلاغات(?:\s+المختارة)?|الأعمال\s+المنجزة\s+من\s+التذاكر|التقرير\s+البلاغات\s+التالية(?:\s+بحالاتها\s+الموضحة)?)\s*(?:ما\s+يلي)?[:：]?\s*$/u',
                        '',
                        $sentence
                    ) ?? $sentence;
                    if (preg_match('/^نفيد\s+سعادتكم/u', $sentence) === 1
                        && preg_match('/تنزيل\s+وتثبيت\s+البرامج|تطوير\s+أنظمة\s+أجهزة|تطوير\s+قطع\s+أجهزة/u', $sentence) === 1) {
                        $sentence = 'نرفع إلى سعادتكم تقرير البلاغات المشمولة بهذا التقرير، وذلك خلال الفترة الموضحة أعلاه.';
                    } elseif (preg_match('/^وقد\s+شمل\s+العمل\s+(?:حصر\s+البرامج|تحديث\s+أنظمة\s+التشغيل|ترقية\s+واستبدال\s+القطع)/u', $sentence) === 1) {
                        $sentence = 'وتوضح قائمة البلاغات حالة كل بلاغ والمكان المرتبط به والمسؤول عنه، بما يتيح متابعة ما تم إنجازه وما لا يزال قيد المعالجة.';
                    } elseif (preg_match('/^ومرفق\s+لكم\s+صور\s+توثيقية\s+من\s+المعامل\s+بعد\s+الانتهاء\s+من\s+أعمال\s+(?:تنزيل\s+البرامج|تطوير\s+الأنظمة|تطوير\s+القطع)/u', $sentence) === 1) {
                        $sentence = 'ومرفق لكم الصور التوثيقية المرتبطة بهذا التقرير.';
                    }
                    if (trim($sentence) !== '') {
                        $mapped[] = trim($sentence);
                    }
                }
                $paragraph = implode(' ', $mapped);
            }

            if ($places !== []) {
                // قائمة الأماكن/المقرات داخل المتن تُستبدل بإشارة عامة؛
                // التفاصيل في قسم الأماكن المشمولة مرة واحدة.
                $paragraph = preg_replace(
                    '/(على\s+أجهزة\s+|في\s+|أجهزة\s+)?(?:معامل|قاعات|مستودعات\s+ومكاتب)\s+.+?\s+بمقرات\s+.+?(?=،\s*(?:وذلك|في\s+الفترة)|\.|$)/u',
                    '$1الأماكن المشمولة بهذا التقرير',
                    $paragraph
                ) ?? $paragraph;
                $paragraph = preg_replace(
                    '/بمقرات\s+.+?(?=،\s*(?:وذلك|في\s+الفترة)|\.|$)/u',
                    'بالمقرات المشمولة بهذا التقرير',
                    $paragraph
                ) ?? $paragraph;
            }
            if ($hasMeta) {
                $paragraph = preg_replace(
                    '/،\s*وذلك\s+خلال\s+.+?،\s*في\s+الفترة\s+من\s+\d{4}-\d{2}-\d{2}\s+إلى\s+\d{4}-\d{2}-\d{2}/u',
                    '، وذلك خلال الفترة الموضحة أعلاه',
                    $paragraph
                ) ?? $paragraph;
                $paragraph = preg_replace(
                    '/،\s*في\s+الفترة\s+من\s+\d{4}-\d{2}-\d{2}\s+إلى\s+\d{4}-\d{2}-\d{2}/u',
                    '، خلال الفترة الموضحة أعلاه',
                    $paragraph
                ) ?? $paragraph;
            }
            return trim(preg_replace('/[ \t]+/u', ' ', $paragraph) ?? $paragraph);
        };

        $cleanBlock = function (string $text, array $seenParagraphs = []) use (
            $isAutoHeading, $isAutoTicketLine, $isPlaceListLine, $transformParagraph, $subject
        ): array {
            $paragraphs = preg_split('/\R{2,}/u', trim($text)) ?: [];
            $out = [];
            $seenLines = [];
            foreach ($paragraphs as $paragraph) {
                $lines = preg_split('/\R/u', trim($paragraph)) ?: [];
                $kept = [];
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '' || $isAutoHeading($line) || $isAutoTicketLine($line) || $isPlaceListLine($line)) {
                        continue;
                    }
                    if ($subject !== '' && self::reportTextKey($line) === self::reportTextKey($subject)) {
                        continue;
                    }
                    $lineKey = self::reportTextKey($line);
                    if ($lineKey !== '' && isset($seenLines[$lineKey])) {
                        continue;
                    }
                    $seenLines[$lineKey] = true;
                    $kept[] = $line;
                }
                if ($kept === []) {
                    continue;
                }
                $cleanParagraph = $transformParagraph(implode("\n", $kept));
                if ($cleanParagraph === '' || $isAutoHeading($cleanParagraph)) {
                    continue;
                }
                $paragraphKey = self::reportTextKey($cleanParagraph);
                if ($paragraphKey !== '' && isset($seenParagraphs[$paragraphKey])) {
                    continue;
                }
                $seenParagraphs[$paragraphKey] = true;
                $out[] = $cleanParagraph;
            }
            return [implode("\n\n", $out), $seenParagraphs];
        };

        [$cleanBody, $seenParagraphs] = $cleanBlock($body);
        // تفاصيل العمل لا تعيد فقرات المتن ولا أسطر البلاغات المولّدة
        [$cleanWork] = $cleanBlock($workDetails, $seenParagraphs);
        return [$cleanBody, $cleanWork];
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
            $like = Database::likeContains($q);
            $where[] = '(r.subject LIKE :q1 OR r.body LIKE :q2 OR r.semester LIKE :q3 OR r.labs LIKE :q4 OR r.selected_labs LIKE :q5 OR r.selected_classrooms LIKE :q6 OR r.selected_warehouses_offices LIKE :q7)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
            $params[':q6'] = $like;
            $params[':q7'] = $like;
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

        // النطاق: مدير/مشرف الكل، مسؤول قسم قسمه، والبقية (فني...)
        // تقاريرهم بس. بدون الهيلبر نقفل على تقارير المستخدم نفسه
        // بدل فتح الكل (مسؤول القسم يضيق لتقاريره، لا يتوسع).
        $departmentScope = function_exists('departmentOfficialReportScopeSql')
            ? departmentOfficialReportScopeSql('r', $params, 'dept_or')
            : $this->ownScopeFallbackSql($params);
        $sql = "SELECT r.*,
                       u.name AS creator_name,
                       (SELECT COUNT(*) FROM official_report_photos p WHERE p.report_id = r.id) AS photo_count
                FROM official_reports r
                LEFT JOIN users u ON u.id = r.created_by"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : ' WHERE 1=1')
            . $departmentScope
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
            // نفس نطاق القائمة: عرض/تعديل/حذف/نسخ/صور/طباعة كلها
            // تمر من هنا، فغير المسموح يرجع null كأنه غير موجود.
            if (function_exists('canAccessDepartmentOfficialReport')) {
                if (!canAccessDepartmentOfficialReport($row)) {
                    return null;
                }
            } elseif (!$this->canAccessOwnScopeFallback($row)) {
                return null;
            }
            return $row;
        } catch (Throwable $e) {
            error_log('[OfficialReport::getById] ' . $e->getMessage());
            return null;
        }
    }

    /** مدير/مشرف؟ بديل محلي إن غاب هيلبر عزل الأقسام. */
    private function isManagerOrSuperFallback(): bool
    {
        if ((function_exists('isManager') && isManager())
            || (function_exists('isSuperAdmin') && isSuperAdmin())) {
            return true;
        }
        $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : mb_strtolower(trim((string)($_SESSION['user_role'] ?? '')));
        return in_array($role, ['manager', 'superadmin', 'super_admin'], true);
    }

    /** شرط SQL احتياطي بدون الهيلبر: الكل للمدير/المشرف، وتقارير المستخدم للبقية. */
    private function ownScopeFallbackSql(array &$params): string
    {
        if ($this->isManagerOrSuperFallback()) {
            return '';
        }
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            return ' AND 1=0 ';
        }
        $params[':own_or_uid'] = $uid;
        return ' AND r.created_by = :own_or_uid ';
    }

    /** فحص تقرير واحد احتياطياً بدون الهيلبر، بنفس قاعدة القائمة. */
    private function canAccessOwnScopeFallback($row): bool
    {
        if ($this->isManagerOrSuperFallback()) {
            return true;
        }
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid > 0 && (int)($row->created_by ?? 0) === $uid) {
            return true;
        }
        // المسؤول المطلوب منه الاعتماد يفتح التقرير ليحسمه بنفسه
        $formData = is_array($row->form_data_list ?? null) ? $row->form_data_list : [];
        return $uid > 0 && (int)($formData['signature_admin_user_id'] ?? 0) === $uid;
    }

    public function create(array $data): int
    {
        try {
            $d = self::normalizeData($data);
            $this->db->query("INSERT INTO official_reports
                                (type, subject, semester, date_from, date_to, campuses, labs, selected_labs, selected_classrooms, selected_warehouses_offices, selected_tickets, org_line, body, team, form_data, created_by)
                              VALUES
                                (:type, :subject, :semester, :date_from, :date_to, :campuses, :labs, :selected_labs, :selected_classrooms, :selected_warehouses_offices, :selected_tickets, :org_line, :body, :team, :form_data, :created_by)");
            $this->bindData($d, true);
            $this->db->execute();
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log('[OfficialReport::create] ' . $e->getMessage());
            return 0;
        }
    }

    /** ملاحظة: created_by لا يتغير بالتعديل حتى يبقى المنشئ الأصلي موثقاً */
    public function update(int $id, array $data, ?string $expectedFormData = null): bool
    {
        if ($id <= 0) {
            return false;
        }
        try {
            $d = self::normalizeData($data);
            $this->db->query("UPDATE official_reports SET
                                type = :type, subject = :subject, semester = :semester,
                                date_from = :date_from, date_to = :date_to,
                                campuses = :campuses, labs = :labs, selected_labs = :selected_labs, selected_classrooms = :selected_classrooms, selected_warehouses_offices = :selected_warehouses_offices, selected_tickets = :selected_tickets, org_line = :org_line,
                                body = :body, team = :team, form_data = :form_data
                              WHERE id = :id"
                              . ($expectedFormData !== null
                                  ? " AND form_data <=> :expected_form_data" : ""));
            $this->bindData($d, false);
            $this->db->bind(':id', $id);
            if ($expectedFormData !== null) {
                $this->db->bind(':expected_form_data',
                    $expectedFormData !== '' ? $expectedFormData : null);
            }
            if (!$this->db->execute()) {
                return false;
            }
            // شرط form_data لم يطابق: تغيّر التقرير (حسم اعتماد مثلاً)
            // منذ القراءة، فلا ندهسه. بلا شرط، التنفيذ الناجح كافٍ
            // حتى لو لم يتغير أي عمود فعلياً.
            return $expectedFormData === null || $this->db->rowCount() > 0
                || $this->formDataMatches($id, $d['form_data']);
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
        // النسخة تقرير جديد بمالك جديد: لا تنتقل توقيعات الأصل إليها
        $copyFormData = (array)($source->form_data_list ?? []);
        $copyFormData['signature_mode'] = 'none';
        $copyFormData['signature_tech_data'] = '';
        $copyFormData['signature_admin_user_id'] = 0;
        $copyFormData['signature_admin_data'] = '';
        $copyFormData['signature_admin_status'] = '';
        $copyFormData['signature_admin_name'] = '';
        $copyFormData['signature_admin_requested_at'] = '';
        $copyFormData['signature_admin_decided_at'] = '';
        $copyFormData['signature_admin_reject_reason'] = '';
        $suffix = ' (نسخة)';
        $subject = mb_substr(renamedTicketSubject((string)$source->subject), 0, 255 - mb_strlen($suffix)) . $suffix;
        $newId = $this->create([
            'type'       => (string)$source->type,
            'subject'    => $subject,
            'semester'   => (string)$source->semester,
            'date_from'  => $source->date_from,
            'date_to'    => $source->date_to,
            'campuses'   => $source->campuses_list,
            'form_data'  => $copyFormData,
            'labs'       => (string)($source->labs ?? ''),
            'selected_labs' => $source->selected_labs_list ?? [],
            'selected_classrooms' => $source->selected_classrooms_list ?? [],
            'selected_warehouses_offices' => $source->selected_warehouses_offices_list ?? [],
            'selected_tickets' => $source->selected_tickets_list ?? [],
            'org_line'   => (string)$source->org_line,
            'body'       => (string)($source->body ?? ''),
            'team'       => $source->team_list,
            'created_by' => $userId,
        ]);
        if ($newId <= 0) {
            return 0;
        }
        foreach ($this->getPhotos($id) as $photo) {
            $this->addPhoto($newId, (string)$photo->file_path, (string)$photo->caption, (int)$photo->sort_order,
                isset($photo->source_ticket_attachment_id) && $photo->source_ticket_attachment_id !== null
                    ? (int)$photo->source_ticket_attachment_id : null);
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

    public function addPhoto(int $reportId, string $path, string $caption, int $sort, ?int $sourceTicketAttachmentId = null): int
    {
        if ($reportId <= 0 || trim($path) === '') {
            return 0;
        }
        try {
            $this->db->query('INSERT INTO official_report_photos (report_id, file_path, caption, sort_order, source_ticket_attachment_id)
                              VALUES (:report_id, :file_path, :caption, :sort_order, :source_id)');
            $this->db->bind(':report_id', $reportId);
            $this->db->bind(':file_path', mb_substr(trim($path), 0, 255));
            $this->db->bind(':caption', mb_substr(trim($caption), 0, 255));
            $this->db->bind(':sort_order', $sort);
            $this->db->bind(':source_id', $sourceTicketAttachmentId !== null && $sourceTicketAttachmentId > 0 ? $sourceTicketAttachmentId : null);
            $this->db->execute();
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            // عمود المصدر قد لا يكون أُضيف بعد بقاعدة قديمة: أعد المحاولة بدونه
            try {
                $this->db->query('INSERT INTO official_report_photos (report_id, file_path, caption, sort_order)
                                  VALUES (:report_id, :file_path, :caption, :sort_order)');
                $this->db->bind(':report_id', $reportId);
                $this->db->bind(':file_path', mb_substr(trim($path), 0, 255));
                $this->db->bind(':caption', mb_substr(trim($caption), 0, 255));
                $this->db->bind(':sort_order', $sort);
                $this->db->execute();
                return (int)$this->db->lastInsertId();
            } catch (Throwable $e2) {
                error_log('[OfficialReport::addPhoto] ' . $e2->getMessage());
                return 0;
            }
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
        $decodedForm = json_decode((string)($row->form_data ?? ''), true);
        $row->form_data_list = self::normalizeFormData(is_array($decodedForm) ? $decodedForm : []);
        $row->team_list = self::decodeList($row->team ?? null);
        $row->selected_labs_list = self::normalizeSelectedLabs($row->selected_labs ?? null);
        $row->selected_classrooms_list = self::normalizeSelectedClassrooms($row->selected_classrooms ?? null);
        $row->selected_warehouses_offices_list = self::normalizeSelectedWarehousesOffices($row->selected_warehouses_offices ?? null);
        $row->selected_tickets_list = self::normalizeSelectedTickets($row->selected_tickets ?? null);
        $combinedPlaces = [];
        foreach (self::combinedSelectedPlaces(
            $row->selected_labs_list,
            $row->selected_classrooms_list,
            $row->selected_warehouses_offices_list
        ) as $campusPlaces) {
            $combinedPlaces = array_merge($combinedPlaces, $campusPlaces);
        }
        [$row->body, $row->labs] = self::cleanReportNarrative(
            (string)($row->body ?? ''),
            (string)($row->labs ?? ''),
            $row->selected_tickets_list,
            $combinedPlaces,
            [
                'subject' => renamedTicketSubject((string)($row->subject ?? '')),
                'type' => (string)($row->type ?? ''),
                'has_meta' => trim((string)($row->semester ?? '')) !== ''
                    || trim((string)($row->date_from ?? '')) !== ''
                    || trim((string)($row->date_to ?? '')) !== '',
            ]
        );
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
        $seen = [];
        foreach ($value as $item) {
            $item = trim((string)$item);
            $key = self::reportTextKey($item);
            if ($item !== '' && $key !== '' && !isset($seen[$key])) {
                $seen[$key] = true;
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
            $idKey = $id > 0 ? 'id:' . $id : '';
            $nameKey = 'name:' . self::reportTextKey($campus) . '|' . self::reportTextKey($name);
            if (($idKey !== '' && isset($seen[$idKey])) || isset($seen[$nameKey])) {
                continue;
            }
            if ($idKey !== '') { $seen[$idKey] = true; }
            $seen[$nameKey] = true;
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

    /**
     * لقطة القاعات المختارة:
     * [{id, name, campus, building, capacity, readiness}, ...]
     * readiness نسبة جاهزية وقت الحفظ (0-100) أو null لقاعة بلا عناصر.
     * تُحفظ كما كانت وقت إنشاء/تعديل التقرير حتى لو تغيرت القاعة لاحقاً.
     */
    public static function normalizeSelectedClassrooms($value): array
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
            $building = mb_substr(trim((string)($item['building'] ?? '')), 0, 190);
            if ($name === '') {
                continue;
            }
            $idKey = $id > 0 ? 'id:' . $id : '';
            $nameKey = 'name:' . self::reportTextKey($campus) . '|' . self::reportTextKey($building) . '|' . self::reportTextKey($name);
            if (($idKey !== '' && isset($seen[$idKey])) || isset($seen[$nameKey])) {
                continue;
            }
            if ($idKey !== '') { $seen[$idKey] = true; }
            $seen[$nameKey] = true;
            $readiness = $item['readiness'] ?? null;
            $out[] = [
                'id' => $id,
                'name' => $name,
                'campus' => $campus,
                'building' => $building,
                'capacity' => max(0, (int)($item['capacity'] ?? 0)),
                'readiness' => is_numeric($readiness)
                    ? max(0, min(100, (int)round((float)$readiness)))
                    : null,
            ];
            if (count($out) >= 500) {
                break;
            }
        }
        return $out;
    }

    /** تجميع لقطة القاعات حسب المقر مع الحفاظ على ترتيب ظهور المقرات */
    public static function groupSelectedClassrooms($value): array
    {
        $groups = [];
        foreach (self::normalizeSelectedClassrooms($value) as $room) {
            $groups[$room['campus']][] = $room;
        }
        return $groups;
    }

    /** صياغة القاعات المختارة كنص لعنصر {classrooms} في قالب الخطاب */
    public static function formatSelectedClassrooms($value): string
    {
        $parts = [];
        foreach (self::groupSelectedClassrooms($value) as $campus => $rooms) {
            $names = implode('، ', array_map(
                fn($room) => $room['building'] !== '' ? $room['building'] . ' - ' . $room['name'] : $room['name'],
                $rooms
            ));
            $parts[] = $campus !== '' ? $campus . ': ' . $names : $names;
        }
        return implode('؛ ', $parts);
    }

    /**
     * لقطة المستودعات والمكاتب المختارة:
     * [{id, name, campus, building, place_type, capacity, items_total}, ...]
     * place_type إما warehouse أو office، وتُحفظ كما كانت وقت الحفظ.
     */
    public static function normalizeSelectedWarehousesOffices($value): array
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
            $building = mb_substr(trim((string)($item['building'] ?? '')), 0, 190);
            $placeType = (string)($item['place_type'] ?? $item['type'] ?? '');
            if ($name === '' || !in_array($placeType, ['warehouse', 'office'], true)) {
                continue;
            }
            $idKey = $id > 0 ? 'id:' . $id : '';
            $nameKey = 'name:' . $placeType . '|' . self::reportTextKey($campus) . '|' . self::reportTextKey($building) . '|' . self::reportTextKey($name);
            if (($idKey !== '' && isset($seen[$idKey])) || isset($seen[$nameKey])) {
                continue;
            }
            if ($idKey !== '') { $seen[$idKey] = true; }
            $seen[$nameKey] = true;
            $out[] = [
                'id' => $id,
                'name' => $name,
                'campus' => $campus,
                'building' => $building,
                'place_type' => $placeType,
                'type' => $placeType,
                'capacity' => max(0, (int)($item['capacity'] ?? 0)),
                'items_total' => max(0, (int)($item['items_total'] ?? 0)),
            ];
            if (count($out) >= 500) {
                break;
            }
        }
        return $out;
    }

    public static function groupSelectedWarehousesOffices($value): array
    {
        $groups = [];
        foreach (self::normalizeSelectedWarehousesOffices($value) as $room) {
            $groups[$room['campus']][] = $room;
        }
        return $groups;
    }

    /** صياغة المستودعات والمكاتب كنص لعنصر {warehouses_offices} */
    public static function formatSelectedWarehousesOffices($value): string
    {
        $parts = [];
        foreach (self::groupSelectedWarehousesOffices($value) as $campus => $rooms) {
            $names = implode('، ', array_map(
                fn($room) => $room['building'] !== '' ? $room['building'] . ' - ' . $room['name'] : $room['name'],
                $rooms
            ));
            $parts[] = $campus !== '' ? $campus . ': ' . $names : $names;
        }
        return implode('؛ ', $parts);
    }

    /**
     * لقطة التذاكر المنجزة المختارة:
     * [{id, ticket_no, subject, status, priority, created_at, closed_at,
     *   department, department_label, places:[{type,id,name,campus}], assignee}, ...]
     * أي حالة (مفتوحة أو منجزة)؛ closed_at فاضي لغير المنجزة.
     * تُحفظ كما كانت وقت الحفظ حتى تبقى الطباعة سليمة لو حُذفت التذكرة لاحقاً.
     */
    public static function normalizeSelectedTickets($value): array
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
            $subject = mb_substr(trim((string)($item['subject'] ?? '')), 0, 255);
            if ($id <= 0 || $subject === '') {
                continue;
            }
            $places = [];
            $seenPlaces = [];
            foreach ((array)($item['places'] ?? []) as $place) {
                if (is_string($place)) {
                    $place = ['type' => '', 'id' => 0, 'name' => $place, 'campus' => ''];
                }
                $place = is_object($place) ? (array)$place : $place;
                if (!is_array($place)) {
                    continue;
                }
                $placeType = in_array(($place['type'] ?? ''), ['lab', 'classroom', 'warehouse', 'office'], true) ? (string)$place['type'] : '';
                $placeId = (int)($place['id'] ?? 0);
                $placeName = mb_substr(trim((string)($place['name'] ?? '')), 0, 190);
                $placeCampus = mb_substr(trim((string)($place['campus'] ?? '')), 0, 190);
                if ($placeName === '') {
                    continue;
                }
                $placeBuilding = mb_substr(trim((string)($place['building'] ?? '')), 0, 190);
                $placeFamily = in_array($placeType, ['lab', 'classroom'], true) ? 'learning' : $placeType;
                $placeIdKey = $placeId > 0 ? 'id:' . $placeType . ':' . $placeId : '';
                $placeNameKey = 'name:' . $placeFamily . ':' . self::reportTextKey($placeCampus) . '|'
                    . self::reportPlaceBuildingKey($placeName, $placeBuilding) . '|'
                    . self::reportPlaceCoreKey($placeName, $placeBuilding);
                if (($placeIdKey !== '' && isset($seenPlaces[$placeIdKey])) || isset($seenPlaces[$placeNameKey])) {
                    continue;
                }
                if ($placeIdKey !== '') { $seenPlaces[$placeIdKey] = true; }
                $seenPlaces[$placeNameKey] = true;
                $places[] = ['type' => $placeType, 'id' => $placeId, 'name' => $placeName, 'campus' => $placeCampus,
                             'building' => $placeBuilding];
            }
            $closedAt = trim((string)($item['closed_at'] ?? ''));
            $createdAt = trim((string)($item['created_at'] ?? ''));
            $department = mb_substr(trim((string)($item['department'] ?? '')), 0, 100);
            $departmentLabel = mb_substr(trim((string)($item['department_label'] ?? '')), 0, 190);
            if (($departmentLabel === '' || $departmentLabel === $department) && $department !== ''
                && function_exists('ticketDepartmentLabel')) {
                $departmentLabel = ticketDepartmentLabel($department);
            }
            // لقطة قديمة باسم «قسم القاعات/المعامل» الافتراضي تنعرض
            // وتُحفظ بالاسم الجديد، بدون لمس اسم مخصص ثاني
            if ($department !== '' && function_exists('renamedTicketDepartmentLabel')) {
                $departmentLabel = renamedTicketDepartmentLabel(
                    $department, $departmentLabel, 'ar'
                );
            }
            $ticketNo = mb_substr(trim((string)($item['ticket_no'] ?? '')), 0, 40);
            $status = mb_substr(trim((string)($item['status'] ?? '')), 0, 60);
            $assignee = mb_substr(trim((string)($item['assignee'] ?? '')), 0, 190);
            $createdDate = preg_match('/^\d{4}-\d{2}-\d{2}/', $createdAt) ? substr($createdAt, 0, 10) : '';
            $closedDate = preg_match('/^\d{4}-\d{2}-\d{2}/', $closedAt) ? substr($closedAt, 0, 10) : '';
            $placeKeys = array_map(
                fn($place) => self::reportTextKey(($place['campus'] ?? '') . ' ' . ($place['building'] ?? '') . ' ' . ($place['name'] ?? '')),
                $places
            );
            sort($placeKeys);
            $ticketKeys = ['id:' . $id];
            if ($ticketNo !== '') {
                $ticketKeys[] = 'no:' . self::reportTextKey($ticketNo);
            }
            $ticketKeys[] = 'row:' . self::reportTextKey($subject) . '|' . $createdDate . '|' . $closedDate
                . '|' . self::reportTextKey($status) . '|' . self::reportTextKey($assignee)
                . '|' . implode(',', $placeKeys);
            foreach ($ticketKeys as $ticketKey) {
                if (isset($seen[$ticketKey])) {
                    continue 2;
                }
            }
            foreach ($ticketKeys as $ticketKey) {
                $seen[$ticketKey] = true;
            }
            $out[] = [
                'id' => $id,
                'ticket_no' => $ticketNo,
                'subject' => $subject,
                'status' => $status,
                'priority' => mb_substr(trim((string)($item['priority'] ?? '')), 0, 60),
                'created_at' => $createdDate,
                'closed_at' => $closedDate,
                'department' => $department,
                'department_label' => $departmentLabel,
                'places' => $places,
                'assignee' => $assignee,
                'assignee_id' => max(0, (int)($item['assignee_id'] ?? 0)),
            ];
            if (count($out) >= 500) {
                break;
            }
        }
        return $out;
    }

    /** سطر واحد لعرض مكان من لقطة تذكرة: «المقر — الاسم» */
    public static function formatTicketPlace(array $place): string
    {
        $name = trim((string)($place['name'] ?? ''));
        $campus = trim((string)($place['campus'] ?? ''));
        return $campus !== '' && $name !== '' ? $campus . ' — ' . $name : ($name !== '' ? $name : $campus);
    }

    // ---------- ربط التذاكر المنجزة بالتقرير ----------
    // ملاحظة: جدول ticket_places (تذكرة بعدة أماكن) قد يوجد أو لا؛ كل
    // الاستعلامات هنا تتحقق من وجوده وتدمج أماكنه مع lab_id/classroom_id
    // القديمة في tickets (بدون تكرار) حتى تعمل قبل الترحيل وبعده.

    /** حالات التذكرة المنجزة القابلة للسحب للتقرير */
    public const COMPLETED_TICKET_STATUSES = ['Closed', 'Resolved', 'مغلقة', 'مغلق', 'تم الحل'];

    private static array $tableExistsCache = [];
    private static array $columnExistsCache = [];

    private function tableExists(string $table): bool
    {
        if (isset(self::$tableExistsCache[$table])) {
            return self::$tableExistsCache[$table];
        }
        try {
            $this->db->query('SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table LIMIT 1');
            $this->db->bind(':table', $table);
            return self::$tableExistsCache[$table] = (bool)$this->db->single();
        } catch (Throwable $e) {
            return self::$tableExistsCache[$table] = false;
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (isset(self::$columnExistsCache[$key])) {
            return self::$columnExistsCache[$key];
        }
        try {
            $this->db->query('SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table
                                AND COLUMN_NAME = :column LIMIT 1');
            $this->db->bind(':table', $table);
            $this->db->bind(':column', $column);
            return self::$columnExistsCache[$key] = (bool)$this->db->single();
        } catch (Throwable $e) {
            return self::$columnExistsCache[$key] = false;
        }
    }

    /** قائمة placeholders مربوطة للمواقع المسموحة (مفاتيح فريدة لكل ظهور) */
    private function allowedInList(array &$binds, string $prefix, string $tag, array $cleanLocs): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'rb';
        $tag = preg_replace('/[^A-Za-z0-9_]/', '_', $tag) ?: 'loc';
        $placeholders = [];
        foreach ($cleanLocs as $idx => $lid) {
            $key = ':' . $prefix . '_' . $tag . $idx;
            $placeholders[] = $key;
            $binds[$key] = $lid;
        }
        return implode(',', $placeholders);
    }

    /**
     * شرط مطابقة مكان واحد (معمل/قاعة بالاسم المستعار $alias) لنطاق
     * المواقع — نفس منطق Ticket::placeMatchSql: location_id ضمن المسموح،
     * أو اسم المقر يطابق اسم موقع مسموح (بديل غير المتزامن)، وللقاعات
     * اسم المبنى أو «المبنى - القاعة» بشرط أن يكون الموقع الأب هو المقر
     * نفسه (منع تسرب عبر المقرات بنفس اسم المبنى). null عند نقص الجداول.
     */
    private function placeMatchSql(string $alias, bool $isClassroom, array &$binds, string $prefix, string $tag, array $cleanLocs): ?string
    {
        $alias = preg_replace('/[^A-Za-z0-9_]/', '_', $alias) ?: 'pl';
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'rb';
        $tag = preg_replace('/[^A-Za-z0-9_]/', '_', $tag) ?: 'pl';
        $table = $isClassroom ? 'classrooms' : 'labs';
        $conds = [];
        if ($this->columnExists($table, 'location_id')) {
            $conds[] = "{$alias}.location_id IN (" . $this->allowedInList($binds, $prefix, $tag . 'l', $cleanLocs) . ')';
        }
        $locationsOk = $this->columnExists('locations', 'name_ar')
            && $this->columnExists('locations', 'name_en')
            && $this->columnExists('locations', 'parent_id');
        if ($locationsOk && $this->columnExists($table, 'campus')) {
            $cl = $prefix . '_' . $tag . 'cl';
            $conds[] = "(TRIM({$alias}.campus) <> '' AND EXISTS (
                SELECT 1 FROM locations {$cl}
                WHERE {$cl}.id IN (" . $this->allowedInList($binds, $prefix, $tag . 'c', $cleanLocs) . ")
                  AND (TRIM({$cl}.name_ar) = TRIM({$alias}.campus)
                       OR TRIM({$cl}.name_en) = TRIM({$alias}.campus))))";
            if ($isClassroom
                && $this->columnExists('classrooms', 'building')
                && $this->columnExists('classrooms', 'name')) {
                $bl = $prefix . '_' . $tag . 'bl';
                $bp = $prefix . '_' . $tag . 'bp';
                $conds[] = "(TRIM({$alias}.building) <> '' AND TRIM({$alias}.campus) <> '' AND EXISTS (
                    SELECT 1 FROM locations {$bl}
                    JOIN locations {$bp} ON {$bp}.id = {$bl}.parent_id
                    WHERE {$bl}.id IN (" . $this->allowedInList($binds, $prefix, $tag . 'b', $cleanLocs) . ")
                      AND (TRIM({$bl}.name_ar) = TRIM({$alias}.building)
                           OR TRIM({$bl}.name_en) = TRIM({$alias}.building)
                           OR TRIM({$bl}.name_ar) = CONCAT(TRIM({$alias}.building), ' - ', TRIM({$alias}.name))
                           OR TRIM({$bl}.name_en) = CONCAT(TRIM({$alias}.building), ' - ', TRIM({$alias}.name)))
                      AND (TRIM({$bp}.name_ar) = TRIM({$alias}.campus)
                           OR TRIM({$bp}.name_en) = TRIM({$alias}.campus))))";
            }
        }
        return $conds === [] ? null : '(' . implode(' OR ', $conds) . ')';
    }

    /**
     * شرط رؤية التذكرة (بالاسم المستعار t) عبر أي مكان مرتبط بها ضمن
     * النطاق: ticket_places أو عمودا lab_id/classroom_id القديمين.
     * الأسماء المستعارة داخل EXISTS مسبوقة بـ $prefix فلا تتصادم مع
     * p/t/a/lb/cr في استعلامي التذاكر المنجزة وخريطة الأعطال.
     */
    private function placeScopeSql(array &$binds, string $prefix, array $cleanLocs): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'rb';
        $exists = [];
        if ($this->tableExists('ticket_places') && $this->tableExists('labs')) {
            $tp = $prefix . '_tpl_tp';
            $pl = $prefix . '_tpl';
            $match = $this->placeMatchSql($pl, false, $binds, $prefix, 'tpl', $cleanLocs);
            if ($match !== null) {
                $exists[] = "EXISTS (SELECT 1 FROM ticket_places {$tp}
                    JOIN labs {$pl} ON {$pl}.id = {$tp}.place_id
                    WHERE {$tp}.ticket_id = t.id AND {$tp}.place_type = 'lab' AND {$match})";
            }
        }
        if ($this->tableExists('ticket_places') && $this->tableExists('classrooms')) {
            $tp = $prefix . '_tpc_tp';
            $pl = $prefix . '_tpc';
            $match = $this->placeMatchSql($pl, true, $binds, $prefix, 'tpc', $cleanLocs);
            if ($match !== null) {
                $exists[] = "EXISTS (SELECT 1 FROM ticket_places {$tp}
                    JOIN classrooms {$pl} ON {$pl}.id = {$tp}.place_id
                    WHERE {$tp}.ticket_id = t.id AND {$tp}.place_type = 'classroom' AND {$match})";
            }
        }
        if ($this->tableExists('ticket_places') && $this->tableExists('classrooms')) {
            $tp = $prefix . '_tpw_tp';
            $pl = $prefix . '_tpw';
            $match = $this->placeMatchSql($pl, true, $binds, $prefix, 'tpw', $cleanLocs);
            if ($match !== null) {
                $typeMatch = $this->columnExists('classrooms', 'place_type')
                    ? " AND {$pl}.place_type = {$tp}.place_type" : '';
                $exists[] = "EXISTS (SELECT 1 FROM ticket_places {$tp}
                    JOIN classrooms {$pl} ON {$pl}.id = {$tp}.place_id
                    WHERE {$tp}.ticket_id = t.id AND {$tp}.place_type IN ('warehouse', 'office'){$typeMatch} AND {$match})";
            }
        }
        if ($this->columnExists('tickets', 'lab_id') && $this->tableExists('labs')) {
            $pl = $prefix . '_ll';
            $match = $this->placeMatchSql($pl, false, $binds, $prefix, 'll', $cleanLocs);
            if ($match !== null) {
                $exists[] = "EXISTS (SELECT 1 FROM labs {$pl}
                    WHERE {$pl}.id = t.lab_id AND {$match})";
            }
        }
        if ($this->columnExists('tickets', 'classroom_id') && $this->tableExists('classrooms')) {
            $pl = $prefix . '_lc';
            $match = $this->placeMatchSql($pl, true, $binds, $prefix, 'lc', $cleanLocs);
            if ($match !== null) {
                $exists[] = "EXISTS (SELECT 1 FROM classrooms {$pl}
                    WHERE {$pl}.id = t.classroom_id AND {$match})";
            }
        }
        return $exists === [] ? '' : '(' . implode(' OR ', $exists) . ')';
    }

    /**
     * شرط نطاق رؤية التذاكر — نفس منطق Ticket::buildRbacScopeSql حرفياً:
     * null = الكل، [] = تذاكره (أنشأها/طُلبت له/أُسندت إليه)،
     * [مواقع] = تذاكر أجهزة تلك المواقع أو أي مكان مرتبط بها داخل النطاق
     * + تذاكره. يفترض alias t للتذاكر و a للأصول إن كان $hasAssetJoin.
     */
    private function ticketScopeSql(array &$binds, string $prefix, bool $hasAssetJoin): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'rb_or';
        $departmentScope = function_exists('departmentTicketScopeSql')
            ? departmentTicketScopeSql('t', $binds, $prefix . '_dept', [
                'ticket_places' => $this->tableExists('ticket_places'),
                'lab_id' => $this->columnExists('tickets', 'lab_id'),
                'classroom_id' => $this->columnExists('tickets', 'classroom_id'),
                'team' => $this->columnExists('tickets', 'team'),
                'source' => $this->columnExists('tickets', 'source'),
                'reporter' => $this->columnExists('tickets', 'reporter_email')
                    && $this->columnExists('tickets', 'reporter_phone'),
                'beneficiary_id' => $this->columnExists('tickets', 'beneficiary_id'),
                'manager_escalated' => $this->columnExists('tickets', 'manager_escalated_to'),
                'owner_columns' => array_values(array_filter(
                    ['created_by', 'requested_for_user_id', 'assigned_to'],
                    fn($col) => $this->columnExists('tickets', $col)
                )),
            ]) : '';
        if (!function_exists('getAllowedLocationIds')) {
            return $departmentScope;
        }
        $allowedLocs = getAllowedLocationIds();
        if ($allowedLocs === null) {
            return $departmentScope;
        }
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            return ' AND 1=0 ';
        }
        $ownParts = [];
        foreach (['created_by', 'requested_for_user_id', 'assigned_to', 'manager_escalated_to'] as $i => $col) {
            if ($this->columnExists('tickets', $col)) {
                $key = ':' . $prefix . '_u' . $i;
                $binds[$key] = $uid;
                $ownParts[] = "t.{$col} = {$key}";
            }
        }
        $ownExpr = $ownParts ? '(' . implode(' OR ', $ownParts) . ')' : '1=0';
        $cleanLocs = array_values(array_unique(array_filter(array_map('intval', (array)$allowedLocs), fn($v) => $v > 0)));
        if (empty($cleanLocs)) {
            return " AND {$ownExpr} " . $departmentScope;
        }
        $conds = [];
        if ($hasAssetJoin) {
            $conds[] = 'a.location_id IN (' . $this->allowedInList($binds, $prefix, 'loc', $cleanLocs) . ')';
        }
        $placeScope = $this->placeScopeSql($binds, $prefix, $cleanLocs);
        if ($placeScope !== '') {
            $conds[] = $placeScope;
        }
        $conds[] = $ownExpr;
        return ' AND (' . implode(' OR ', $conds) . ') ' . $departmentScope;
    }

    /**
     * التذاكر المنجزة (Closed/Resolved) المرئية للمستخدم الحالي،
     * كل عنصر بشكل لقطة التقرير + حقول مساعدة للواجهة والتحويل.
     * $onlyIds غير فارغة = تحقق/جلب تلك التذاكر فقط (نفس النطاق والحالة).
     */
    public function getCompletedTickets(array $onlyIds = [], int $limit = 200): array
    {
        return $this->fetchTicketsForOfficialReport($onlyIds, $limit, true);
    }

    /**
     * تذاكر بأي حالة (مفتوحة/قيد المعالجة/منجزة) للتقرير الرسمي،
     * بنفس نطاق الرؤية وعزل القسم حق المنجزة حرفياً. الأرقام مطلوبة:
     * قائمة فاضية ترجع فاضية ولا تجيب كل التذاكر. الترتيب يتبع
     * ترتيب الأرقام الممررة، والحد الأقصى 500.
     */
    public function getTicketsForOfficialReport(array $ids, int $limit = 500): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids), fn($v) => $v > 0
        )));
        if ($ids === []) {
            return [];
        }
        return $this->fetchTicketsForOfficialReport(
            $ids, max(1, min(500, $limit)), false
        );
    }

    /** جلب مشترك: $completedOnly يقيد الحالة للمنجزة، وغيره أي حالة */
    private function fetchTicketsForOfficialReport(array $onlyIds, int $limit, bool $completedOnly): array
    {
        if (!$this->tableExists('tickets')) {
            return [];
        }
        try {
            $hasLabs = $this->tableExists('labs') && $this->columnExists('tickets', 'lab_id');
            $hasRooms = $this->tableExists('classrooms') && $this->columnExists('tickets', 'classroom_id');
            $hasAssets = $this->tableExists('assets') && $this->columnExists('tickets', 'asset_id');
            $closedExpr = $this->columnExists('tickets', 'closed_at')
                ? 'COALESCE(t.closed_at, t.updated_at, t.created_at)'
                : ($this->columnExists('tickets', 'updated_at') ? 'COALESCE(t.updated_at, t.created_at)' : 't.created_at');

            $binds = [];
            $where = '1=1';
            if ($completedOnly) {
                $statusPlaceholders = [];
                foreach (self::COMPLETED_TICKET_STATUSES as $i => $status) {
                    $key = ':st' . $i;
                    $statusPlaceholders[] = $key;
                    $binds[$key] = $status;
                }
                $where = 't.status IN (' . implode(',', $statusPlaceholders) . ')';
            }
            $onlyIds = array_values(array_unique(array_filter(array_map('intval', $onlyIds), fn($v) => $v > 0)));
            if (!empty($onlyIds)) {
                $idPlaceholders = [];
                foreach (array_slice($onlyIds, 0, 500) as $i => $tid) {
                    $key = ':tid' . $i;
                    $idPlaceholders[] = $key;
                    $binds[$key] = $tid;
                }
                $where .= ' AND t.id IN (' . implode(',', $idPlaceholders) . ')';
            }
            $scope = $this->ticketScopeSql($binds, 'rb_or', $hasAssets);
            $binds[':lim'] = max(1, min(500, $limit));

            $sql = 'SELECT t.id, t.subject, t.status, t.created_at, '
                . ($this->columnExists('tickets', 'priority') ? 't.priority,' : "'' AS priority,")
                . ($this->columnExists('tickets', 'team') ? 't.team,' : "'' AS team,")
                . ($this->columnExists('tickets', 'ticket_no') ? 't.ticket_no,' : "NULL AS ticket_no,")
                . " {$closedExpr} AS closed_at,"
                . ($this->columnExists('tickets', 'assigned_to') ? ' t.assigned_to,' : ' NULL AS assigned_to,')
                . ' au.name AS assignee_name,'
                . ($hasLabs ? ' t.lab_id, lb.name AS lab_name, lb.campus AS lab_campus,' : ' NULL AS lab_id, NULL AS lab_name, NULL AS lab_campus,')
                . ($hasRooms ? ' t.classroom_id, cr.name AS classroom_name, cr.campus AS classroom_campus, cr.building AS classroom_building' : ' NULL AS classroom_id, NULL AS classroom_name, NULL AS classroom_campus, NULL AS classroom_building')
                . ' FROM tickets t'
                . ' LEFT JOIN users au ON au.id = t.assigned_to'
                . ($hasAssets ? ' LEFT JOIN assets a ON a.id = t.asset_id' : '')
                . ($hasLabs ? ' LEFT JOIN labs lb ON lb.id = t.lab_id' : '')
                . ($hasRooms ? ' LEFT JOIN classrooms cr ON cr.id = t.classroom_id' : '')
                . " WHERE {$where} {$scope}"
                . ' ORDER BY closed_at DESC, t.id DESC LIMIT :lim';
            $this->db->query($sql);
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $rows = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[OfficialReport::fetchTicketsForOfficialReport] ' . $e->getMessage());
            return [];
        }

        $tickets = [];
        foreach ($rows as $row) {
            $places = [];
            if (!empty($row->lab_id) && trim((string)($row->lab_name ?? '')) !== '') {
                $places[] = ['type' => 'lab', 'id' => (int)$row->lab_id,
                             'name' => trim((string)$row->lab_name), 'campus' => trim((string)($row->lab_campus ?? ''))];
            }
            if (!empty($row->classroom_id) && trim((string)($row->classroom_name ?? '')) !== '') {
                $roomName = trim((string)$row->classroom_name);
                $building = trim((string)($row->classroom_building ?? ''));
                $places[] = ['type' => 'classroom', 'id' => (int)$row->classroom_id,
                             'name' => $building !== '' ? $building . ' - ' . $roomName : $roomName,
                             'campus' => trim((string)($row->classroom_campus ?? ''))];
            }
            $isClosed = class_exists('Ticket')
                ? Ticket::isClosedStatus($row->status ?? '')
                : in_array(trim((string)($row->status ?? '')),
                    self::COMPLETED_TICKET_STATUSES, true);
            $department = trim((string)($row->team ?? ''));
            $tickets[(int)$row->id] = [
                'id' => (int)$row->id,
                'ticket_no' => trim((string)($row->ticket_no ?? '')) !== ''
                    ? trim((string)$row->ticket_no)
                    : 'TCK-' . str_pad((string)(int)$row->id, 6, '0', STR_PAD_LEFT),
                'subject' => renamedTicketSubject(trim((string)($row->subject ?? ''))),
                'status' => trim((string)($row->status ?? '')),
                'priority' => trim((string)($row->priority ?? '')),
                'department' => $department,
                'department_label' => $department !== ''
                    && function_exists('ticketDepartmentLabel')
                    ? ticketDepartmentLabel($department) : $department,
                'created_at' => (string)($row->created_at ?? ''),
                // تاريخ الإغلاق للمنجزة بس؛ المفتوحة ما لها closed_at
                // مضلل من updated_at/created_at
                'closed_at' => $isClosed
                    ? substr((string)($row->closed_at ?? ''), 0, 10) : '',
                'places' => $places,
                'assignee' => trim((string)($row->assignee_name ?? '')),
                'assignee_id' => (int)($row->assigned_to ?? 0),
                'attachment_count' => 0,
            ];
        }
        if (empty($tickets)) {
            return [];
        }

        // أماكن إضافية من جدول الربط ticket_places إن وُجد (دمج بدون تكرار)
        if ($this->tableExists('ticket_places')) {
            try {
                $ids = array_keys($tickets);
                $placeholders = [];
                $binds = [];
                foreach ($ids as $i => $tid) {
                    $key = ':tp' . $i;
                    $placeholders[] = $key;
                    $binds[$key] = $tid;
                }
                $hasLabsTable = $this->tableExists('labs');
                $hasRoomsTable = $this->tableExists('classrooms');
                $sql = 'SELECT tp.ticket_id, tp.place_type, tp.place_id,'
                    . ($hasLabsTable ? ' lb.name AS lab_name, lb.campus AS lab_campus,' : ' NULL AS lab_name, NULL AS lab_campus,')
                    . ($hasRoomsTable ? ' cr.name AS classroom_name, cr.campus AS classroom_campus, cr.building AS classroom_building' : ' NULL AS classroom_name, NULL AS classroom_campus, NULL AS classroom_building')
                    . ' FROM ticket_places tp'
                    . ($hasLabsTable ? " LEFT JOIN labs lb ON tp.place_type = 'lab' AND lb.id = tp.place_id" : '')
                    . ($hasRoomsTable ? " LEFT JOIN classrooms cr ON tp.place_type IN ('classroom', 'warehouse', 'office') AND cr.id = tp.place_id" : '')
                    . ' WHERE tp.ticket_id IN (' . implode(',', $placeholders) . ')'
                    . ' ORDER BY tp.ticket_id ASC, tp.place_type ASC, tp.place_id ASC';
                $this->db->query($sql);
                foreach ($binds as $k => $v) {
                    $this->db->bind($k, $v);
                }
                foreach (($this->db->resultSet() ?: []) as $placeRow) {
                    $tid = (int)$placeRow->ticket_id;
                    if (!isset($tickets[$tid])) {
                        continue;
                    }
                    $type = (string)$placeRow->place_type;
                    if ($type === 'lab') {
                        $name = trim((string)($placeRow->lab_name ?? ''));
                        $campus = trim((string)($placeRow->lab_campus ?? ''));
                    } elseif (in_array($type, ['classroom', 'warehouse', 'office'], true)) {
                        $name = trim((string)($placeRow->classroom_name ?? ''));
                        $building = trim((string)($placeRow->classroom_building ?? ''));
                        if ($building !== '' && $name !== '') {
                            $name = $building . ' - ' . $name;
                        }
                        $campus = trim((string)($placeRow->classroom_campus ?? ''));
                    } else {
                        continue;
                    }
                    if ($name === '') {
                        continue;
                    }
                    $place = ['type' => $type, 'id' => (int)$placeRow->place_id, 'name' => $name, 'campus' => $campus,
                              'building' => trim((string)($placeRow->classroom_building ?? ''))];
                    $exists = false;
                    foreach ($tickets[$tid]['places'] as $existingPlace) {
                        if ($existingPlace['type'] === $place['type'] && (int)$existingPlace['id'] === $place['id']) {
                            $exists = true;
                            break;
                        }
                    }
                    if (!$exists) {
                        $tickets[$tid]['places'][] = $place;
                    }
                }
            } catch (Throwable $e) {
                error_log('[OfficialReport::fetchTicketsForOfficialReport places] ' . $e->getMessage());
            }
        }

        // عدد المرفقات لكل تذكرة (لتنبيه نسخ الصور بالواجهة)
        if ($this->tableExists('ticket_attachments')) {
            try {
                $placeholders = [];
                $binds = [];
                foreach (array_keys($tickets) as $i => $tid) {
                    $key = ':ta' . $i;
                    $placeholders[] = $key;
                    $binds[$key] = $tid;
                }
                $internalSql = $this->columnExists('ticket_attachments', 'is_internal')
                    ? ' AND is_internal = 0' : '';
                $this->db->query('SELECT ticket_id, COUNT(*) AS cnt FROM ticket_attachments
                                  WHERE ticket_id IN (' . implode(',', $placeholders) . ')' . $internalSql . '
                                  GROUP BY ticket_id');
                foreach ($binds as $k => $v) {
                    $this->db->bind($k, $v);
                }
                foreach (($this->db->resultSet() ?: []) as $countRow) {
                    if (isset($tickets[(int)$countRow->ticket_id])) {
                        $tickets[(int)$countRow->ticket_id]['attachment_count'] = (int)$countRow->cnt;
                    }
                }
            } catch (Throwable $e) {
                error_log('[OfficialReport::fetchTicketsForOfficialReport attachments] ' . $e->getMessage());
            }
        }

        if (!$completedOnly && $onlyIds !== []) {
            $ordered = [];
            foreach ($onlyIds as $tid) {
                if (isset($tickets[$tid])) {
                    $ordered[] = $tickets[$tid];
                }
            }
            return $ordered;
        }
        return array_values($tickets);
    }

    /**
     * مسار قرص آمن لمرفق تذكرة، بصيغتيه: الجديدة الخاصة
     * storage/tickets/ticket_<id>/<file> (خارج public، تحت جذر المشروع)
     * والقديمة uploads/tickets/ticket_<id>/<file> (داخل public).
     * يتحقق من تطابق معرف التذكرة ومن بقاء الملف فعلياً (realpath) داخل
     * مجلد الصيغة نفسها، ويرجع null عند أي اختلاف.
     */
    public static function resolveTicketAttachmentPath(string $path, int $ticketId): ?string
    {
        if ($ticketId <= 0 || !defined('APPROOT')) {
            return null;
        }
        $path = str_replace('\\', '/', trim($path));
        $path = ltrim($path, '/');
        if (strpos($path, 'public/') === 0) {
            $path = substr($path, 7);
        }
        if (!preg_match('#^(storage|uploads)/tickets/ticket_(\d+)/([A-Za-z0-9._-]+)$#', $path, $m)
            || (int)$m[2] !== $ticketId
            || $m[3] === '.' || $m[3] === '..'
            || basename($m[3]) !== $m[3]) {
            return null;
        }
        $baseDir = $m[1] === 'storage'
            ? dirname(APPROOT) . '/storage/tickets/'
            : dirname(APPROOT) . '/public/uploads/tickets/';
        $realBase = realpath($baseDir);
        $realFile = realpath($baseDir . 'ticket_' . $ticketId . '/' . $m[3]);
        if ($realBase === false || $realFile === false
            || strpos($realFile, rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) !== 0
            || !is_file($realFile)) {
            return null;
        }
        return $realFile;
    }

    /** مرفقات التذاكر المختارة (للنسخ كصور تقرير) مرتبة بالتذكرة ثم الإنشاء */
    public function getTicketAttachments(array $ticketIds): array
    {
        $ticketIds = array_values(array_unique(array_filter(array_map('intval', $ticketIds), fn($v) => $v > 0)));
        if (empty($ticketIds) || !$this->tableExists('ticket_attachments')) {
            return [];
        }
        try {
            $placeholders = [];
            $binds = [];
            foreach (array_slice($ticketIds, 0, 500) as $i => $tid) {
                $key = ':at' . $i;
                $placeholders[] = $key;
                $binds[$key] = $tid;
            }
            $internalSql = $this->columnExists('ticket_attachments', 'is_internal')
                ? ' AND is_internal = 0' : '';
            $this->db->query('SELECT id, ticket_id, file_path, original_name FROM ticket_attachments
                              WHERE ticket_id IN (' . implode(',', $placeholders) . ')' . $internalSql . '
                              ORDER BY ticket_id ASC, id ASC');
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[OfficialReport::getTicketAttachments] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * خريطة الأعطال: أكثر 10 معامل/قاعات بلاغات خلال آخر $days يوم
     * (حسب تاريخ إنشاء التذكرة)، ضمن نطاق رؤية المستخدم.
     * الأماكن من ticket_places إن وُجد مدموجة مع lab_id/classroom_id
     * القديمة (UNION يمنع عدّ نفس التذكرة مرتين لنفس المكان).
     */
    public function getFaultMap(int $days = 90, int $limit = 10): array
    {
        if (!$this->tableExists('tickets')) {
            return [];
        }
        $days = in_array($days, [30, 90, 180, 365], true) ? $days : 90;
        try {
            $parts = [];
            if ($this->tableExists('ticket_places')) {
                $parts[] = "SELECT ticket_id, place_type, place_id FROM ticket_places
                            WHERE place_type IN ('lab', 'classroom', 'warehouse', 'office')";
            }
            if ($this->columnExists('tickets', 'lab_id')) {
                $parts[] = "SELECT id AS ticket_id, 'lab' AS place_type, lab_id AS place_id
                            FROM tickets WHERE lab_id IS NOT NULL";
            }
            if ($this->columnExists('tickets', 'classroom_id')) {
                $parts[] = "SELECT id AS ticket_id, 'classroom' AS place_type, classroom_id AS place_id
                            FROM tickets WHERE classroom_id IS NOT NULL";
            }
            if (empty($parts)) {
                return [];
            }
            $hasLabsTable = $this->tableExists('labs');
            $hasRoomsTable = $this->tableExists('classrooms');
            $hasAssets = $this->tableExists('assets') && $this->columnExists('tickets', 'asset_id');

            $binds = [':from_date' => date('Y-m-d', strtotime('-' . ($days - 1) . ' days'))];
            $scope = $this->ticketScopeSql($binds, 'rb_fm', $hasAssets);
            $departmentSection = function_exists('departmentScopeSection')
                ? departmentScopeSection() : null;
            if ($departmentSection === 'warehouses_offices') {
                $scope .= " AND p.place_type IN ('warehouse', 'office') ";
            } elseif ($departmentSection !== null) {
                $scope .= ' AND p.place_type = :dept_place_type ';
                $binds[':dept_place_type'] = $departmentSection === 'labs' ? 'lab' : 'classroom';
            }
            $binds[':lim'] = max(1, min(50, $limit));

            $sql = 'SELECT p.place_type, p.place_id, COUNT(DISTINCT p.ticket_id) AS ticket_count,'
                . ' MAX(t.created_at) AS last_at,'
                . ($hasLabsTable ? ' lb.name AS lab_name, lb.campus AS lab_campus,' : ' NULL AS lab_name, NULL AS lab_campus,')
                . ($hasRoomsTable ? ' cr.name AS classroom_name, cr.campus AS classroom_campus, cr.building AS classroom_building' : ' NULL AS classroom_name, NULL AS classroom_campus, NULL AS classroom_building')
                . ' FROM (' . implode(' UNION ', $parts) . ') p'
                . ' JOIN tickets t ON t.id = p.ticket_id'
                . ($hasAssets ? ' LEFT JOIN assets a ON a.id = t.asset_id' : '')
                . ($hasLabsTable ? " LEFT JOIN labs lb ON p.place_type = 'lab' AND lb.id = p.place_id" : '')
                . ($hasRoomsTable ? " LEFT JOIN classrooms cr ON p.place_type IN ('classroom', 'warehouse', 'office') AND cr.id = p.place_id" : '')
                . ' WHERE t.created_at >= :from_date' . $scope
                . ' GROUP BY p.place_type, p.place_id, lab_name, lab_campus, classroom_name, classroom_campus, classroom_building'
                . ' ORDER BY ticket_count DESC, last_at DESC LIMIT :lim';
            $this->db->query($sql);
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $rows = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[OfficialReport::getFaultMap] ' . $e->getMessage());
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $type = (string)$row->place_type;
            if ($type === 'lab') {
                $name = trim((string)($row->lab_name ?? ''));
                $campus = trim((string)($row->lab_campus ?? ''));
            } else {
                $name = trim((string)($row->classroom_name ?? ''));
                $building = trim((string)($row->classroom_building ?? ''));
                if ($building !== '' && $name !== '') {
                    $name = $building . ' - ' . $name;
                }
                $campus = trim((string)($row->classroom_campus ?? ''));
            }
            if ($name === '') {
                continue; // مكان حُذف من السجلات
            }
            $out[] = [
                'place_type' => $type,
                'place_id' => (int)$row->place_id,
                'name' => $name,
                'campus' => $campus,
                'ticket_count' => (int)$row->ticket_count,
                'last_at' => substr((string)($row->last_at ?? ''), 0, 10),
            ];
        }
        return $out;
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

    /** حقول نموذج التقرير الفني (الجهة/المبنى/المعمل/الجهاز/التوصية) */
    public static function normalizeFormData($raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $out = [];
        foreach (['entity','building','lab','request_no','manufacturer','model','quantity','device_status','description'] as $key) {
            $out[$key] = mb_substr(trim((string)($raw[$key] ?? '')), 0, $key === 'description' ? 2000 : 190);
        }
        // المبنى لحاله والمعمل لحاله: «مبنى 8 - معمل 1» بخانة المعمل
        // وخانة مبنى فاضية تنفصل عند الحفظ والقراءة والطباعة
        [$out['building'], $out['lab']] = self::splitBuildingLab($out['building'], $out['lab']);
        $rec = trim((string)($raw['recommendation'] ?? ''));
        $out['recommendation'] = in_array($rec, ['none','repair','software','replace'], true) ? $rec : '';
        // تقرير سير الاختبارات
        $examSemester = trim((string)($raw['exam_semester'] ?? ''));
        $out['exam_semester'] = in_array($examSemester, ['first','second','summer'], true) ? $examSemester : '';
        $examType = trim((string)($raw['exam_type'] ?? ''));
        $out['exam_type'] = in_array($examType, ['periodic','midterm','final','alternative'], true) ? $examType : '';
        $out['exam_start'] = self::normalizeDate($raw['exam_start'] ?? null) ?? '';
        $out['exam_end'] = self::normalizeDate($raw['exam_end'] ?? null) ?? '';
        // تقرير فحص معمل + أسماء التوقيع
        foreach (['branch','technician_name','admin_name'] as $key) {
            $out[$key] = mb_substr(trim((string)($raw[$key] ?? '')), 0, 190);
        }
        $out['inspection_date'] = self::normalizeDate($raw['inspection_date'] ?? null) ?? '';
        $out['findings'] = mb_substr(trim((string)($raw['findings'] ?? '')), 0, 4000);
        // صفوف معامل متعددة بالتقرير الفني: معمل | عدد | موديل (سطر لكل معمل)
        $rows = [];
        $rawRows = $raw['device_rows'] ?? [];
        if (is_string($rawRows)) {
            $rawRows = preg_split('/\r\n|\r|\n/', $rawRows) ?: [];
        }
        foreach ((array)$rawRows as $row) {
            if (is_string($row)) {
                $parts = array_map('trim', explode('|', $row));
                $row = ['lab' => $parts[0] ?? '', 'quantity' => $parts[1] ?? '', 'model' => $parts[2] ?? ''];
            }
            $row = is_array($row) ? $row : [];
            $lab = mb_substr(trim((string)($row['lab'] ?? '')), 0, 120);
            $qty = mb_substr(trim((string)($row['quantity'] ?? '')), 0, 60);
            $modelName = mb_substr(trim((string)($row['model'] ?? '')), 0, 190);
            if ($lab === '' && $qty === '' && $modelName === '') {
                continue;
            }
            $rows[] = ['lab' => $lab, 'quantity' => $qty, 'model' => $modelName];
            if (count($rows) >= 20) {
                break;
            }
        }
        $out['device_rows'] = $rows;
        // التوقيع: لقطة صورة مع التقرير (محفوظ/مرسوم/بدون) + توقيع الإدارة
        $sigMode = trim((string)($raw['signature_mode'] ?? ''));
        $out['signature_mode'] = in_array($sigMode, ['saved', 'drawn', 'none'], true) ? $sigMode : '';
        foreach (['signature_tech_data', 'signature_admin_data'] as $sigKey) {
            $sig = trim((string)($raw[$sigKey] ?? ''));
            $valid = '';
            if (preg_match('#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#', $sig, $m)) {
                $binary = base64_decode($m[2], true);
                if ($binary !== false && strlen($binary) <= 1024 * 1024) {
                    $info = @getimagesizefromstring($binary);
                    if (is_array($info) && in_array((string)($info['mime'] ?? ''), ['image/png', 'image/jpeg', 'image/webp'], true)) {
                        $valid = $sig;
                    }
                }
            }
            $out[$sigKey] = $valid;
        }
        $out['signature_admin_user_id'] = max(0, (int)($raw['signature_admin_user_id'] ?? 0));
        // اعتماد الإدارة بفعل المسؤول نفسه: اختيار المسؤول طلب اعتماد
        // (pending) لا ختم فوري، والمسؤول وحده يعتمد/يرفض من التقرير.
        // تقارير قديمة مختومة مباشرة (لقطة بلا حالة) تبقى معتمدة كما هي.
        $adminStatus = trim((string)($raw['signature_admin_status'] ?? ''));
        $out['signature_admin_status'] = in_array($adminStatus, ['pending', 'approved', 'rejected'], true)
            ? $adminStatus : '';
        $out['signature_admin_name'] = mb_substr(trim((string)($raw['signature_admin_name'] ?? '')), 0, 190);
        foreach (['signature_admin_requested_at', 'signature_admin_decided_at'] as $dtKey) {
            $dt = trim((string)($raw[$dtKey] ?? ''));
            $out[$dtKey] = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $dt) ? $dt : '';
        }
        $out['signature_admin_reject_reason'] = mb_substr(
            trim((string)($raw['signature_admin_reject_reason'] ?? '')), 0, 500
        );
        // لقطة توقيع الإدارة لا تعيش إلا مع اعتماد فعلي (أو ختم قديم)
        if ($out['signature_admin_status'] === 'pending'
            || $out['signature_admin_status'] === 'rejected') {
            $out['signature_admin_data'] = '';
        }
        if ($out['signature_admin_user_id'] <= 0) {
            $out['signature_admin_status'] = '';
            $out['signature_admin_data'] = '';
            $out['signature_admin_name'] = '';
            $out['signature_admin_requested_at'] = '';
            $out['signature_admin_decided_at'] = '';
            $out['signature_admin_reject_reason'] = '';
        }
        return $out;
    }

    private static function normalizeData(array $data): array
    {
        $type = trim((string)($data['type'] ?? ''));
        $type = in_array($type, self::TYPES, true) ? $type : 'custom';
        $subject = mb_substr(trim((string)($data['subject'] ?? '')), 0, 255);
        $semester = mb_substr(trim((string)($data['semester'] ?? '')), 0, 120);
        $dateFrom = self::normalizeDate($data['date_from'] ?? null);
        $dateTo = self::normalizeDate($data['date_to'] ?? null);
        $selectedLabs = self::normalizeSelectedLabs($data['selected_labs'] ?? []);
        $selectedClassrooms = self::normalizeSelectedClassrooms($data['selected_classrooms'] ?? []);
        $selectedPlaces = self::normalizeSelectedWarehousesOffices($data['selected_warehouses_offices'] ?? []);
        $selectedTickets = self::normalizeSelectedTickets($data['selected_tickets'] ?? []);
        $workDetails = $data['labs'] ?? '';
        if (is_array($workDetails)) {
            $workDetails = implode('، ', self::normalizeList($workDetails));
        }
        $combinedPlaces = [];
        foreach (self::combinedSelectedPlaces($selectedLabs, $selectedClassrooms, $selectedPlaces) as $campusPlaces) {
            $combinedPlaces = array_merge($combinedPlaces, $campusPlaces);
        }
        [$body, $workDetails] = self::cleanReportNarrative(
            trim((string)($data['body'] ?? '')),
            trim((string)$workDetails),
            $selectedTickets,
            $combinedPlaces,
            [
                'subject' => $subject,
                'type' => $type,
                'has_meta' => $semester !== '' || $dateFrom !== null || $dateTo !== null,
            ]
        );
        $createdBy = (int)($data['created_by'] ?? 0);
        return [
            'type'       => $type,
            'subject'    => $subject,
            'semester'   => $semester,
            'date_from'  => $dateFrom,
            'date_to'    => $dateTo,
            'campuses'   => json_encode(self::normalizeList($data['campuses'] ?? []), JSON_UNESCAPED_UNICODE) ?: '[]',
            'labs'       => $workDetails,
            'selected_labs' => json_encode($selectedLabs, JSON_UNESCAPED_UNICODE) ?: '[]',
            'selected_classrooms' => json_encode($selectedClassrooms, JSON_UNESCAPED_UNICODE) ?: '[]',
            'selected_warehouses_offices' => json_encode($selectedPlaces, JSON_UNESCAPED_UNICODE) ?: '[]',
            'selected_tickets' => json_encode($selectedTickets, JSON_UNESCAPED_UNICODE) ?: '[]',
            'org_line'   => mb_substr(trim((string)($data['org_line'] ?? '')), 0, 190),
            'body'       => $body,
            'team'       => json_encode(self::normalizeList($data['team'] ?? []), JSON_UNESCAPED_UNICODE) ?: '[]',
            'form_data'  => json_encode(self::normalizeFormData($data['form_data'] ?? []), JSON_UNESCAPED_UNICODE) ?: '{}',
            'created_by' => $createdBy > 0 ? $createdBy : null,
        ];
    }

    /** حالة اعتماد الإدارة: '' لا طلب، pending بانتظار المسؤول، approved، rejected. الختم القديم المباشر معتمد. */
    public static function adminApprovalState(array $formData): string
    {
        $status = trim((string)($formData['signature_admin_status'] ?? ''));
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            return $status;
        }
        return trim((string)($formData['signature_admin_data'] ?? '')) !== '' ? 'approved' : '';
    }

    /**
     * تحديث form_data فقط بشرط عدم تغيّره منذ القراءة، حتى لا يُحسم
     * طلب اعتماد مرتين أو يُختم على محتوى تغيّر بين القراءة والحسم.
     */
    public function updateFormDataConditional(int $id, array $formData, string $expectedRaw, $expectedRow = null): bool
    {
        if ($id <= 0) {
            return false;
        }
        try {
            // الشرط على المحتوى كله لا form_data بس: تعديل متزامن
            // بالموضوع/النص/الاختيارات يوقف الحسم بدل ختم محتوى جديد
            $cols = ['type', 'subject', 'semester', 'date_from', 'date_to',
                     'campuses', 'labs', 'selected_labs', 'selected_classrooms',
                     'selected_warehouses_offices', 'selected_tickets',
                     'org_line', 'body', 'team'];
            $where = 'id = :id AND form_data <=> :expected';
            $binds = [':expected' => $expectedRaw !== '' ? $expectedRaw : null];
            if ($expectedRow !== null) {
                foreach ($cols as $col) {
                    $where .= " AND {$col} <=> :exp_{$col}";
                    $binds[':exp_' . $col] = is_array($expectedRow)
                        ? ($expectedRow[$col] ?? null)
                        : ($expectedRow->{$col} ?? null);
                }
            }
            $this->db->query("UPDATE official_reports SET form_data = :form_data WHERE {$where}");
            $this->db->bind(':form_data', json_encode(self::normalizeFormData($formData), JSON_UNESCAPED_UNICODE) ?: '{}');
            $this->db->bind(':id', $id);
            foreach ($binds as $key => $value) {
                $this->db->bind($key, $value);
            }
            $this->db->execute();
            return $this->db->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('[OfficialReport::updateFormDataConditional] ' . $e->getMessage());
            return false;
        }
    }

    /** هل form_data الحالي يطابق قيمة معينة؟ (حفظ بلا أي تغيير فعلي) */
    private function formDataMatches(int $id, $expected): bool
    {
        try {
            $this->db->query('SELECT form_data FROM official_reports WHERE id = :id LIMIT 1');
            $this->db->bind(':id', $id);
            $row = $this->db->single();
            return $row && (string)($row->form_data ?? '') === (string)($expected ?? '');
        } catch (Throwable $e) {
            return false;
        }
    }

    private function bindData(array $d, bool $withCreator): void
    {
        foreach (['type', 'subject', 'semester', 'date_from', 'date_to',
                  'campuses', 'labs', 'selected_labs', 'selected_classrooms', 'selected_warehouses_offices', 'selected_tickets', 'org_line', 'body', 'team', 'form_data'] as $field) {
            $this->db->bind(':' . $field, $d[$field]);
        }
        if ($withCreator) {
            $this->db->bind(':created_by', $d['created_by']);
        }
    }
}
