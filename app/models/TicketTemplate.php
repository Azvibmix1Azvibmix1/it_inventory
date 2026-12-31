<?php

/** قوالب بلاغات سريعة قابلة للإدارة من الإعدادات. */
class TicketTemplate
{
    private $db;
    private bool $ready = false;
    private static bool $readyStatic = false;

    public const PRIORITIES = ['Low', 'Medium', 'High', 'Critical'];
    public const ICONS = [
        'bi-projector', 'bi-wifi-off', 'bi-pc-display', 'bi-printer',
        'bi-easel2', 'bi-window-stack', 'bi-snow', 'bi-lightbulb',
        'bi-volume-off', 'bi-droplet-half', 'bi-lightning-charge',
        'bi-chair', 'bi-shield-exclamation',
        'bi-tools', 'bi-question-circle',
    ];

    public function __construct()
    {
        $this->db = new Database();
    }

    private function tableExists(): bool
    {
        try {
            $this->db->query("SHOW TABLES LIKE 'ticket_templates'");
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function ensureTable(): bool
    {
        if ($this->ready || self::$readyStatic) { $this->ready = true; return true; }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `ticket_templates` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `code` VARCHAR(60) NULL,
                `name_ar` VARCHAR(120) NOT NULL,
                `name_en` VARCHAR(120) NOT NULL DEFAULT '',
                `subject_ar` VARCHAR(190) NOT NULL,
                `subject_en` VARCHAR(190) NOT NULL DEFAULT '',
                `description_ar` TEXT NOT NULL,
                `description_en` TEXT NOT NULL,
                `priority` VARCHAR(20) NOT NULL DEFAULT 'Medium',
                `department` VARCHAR(60) NOT NULL DEFAULT 'IT',
                `icon` VARCHAR(60) NOT NULL DEFAULT 'bi-tools',
                `sort_order` INT NOT NULL DEFAULT 0,
                `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                `show_in_qr` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_ticket_template_code` (`code`),
                KEY `idx_ticket_template_enabled_sort` (`is_enabled`, `sort_order`, `id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->execute();
            // بذر الافتراضيات مرة واحدة بعلامة إعداد: يصل لقواعد
            // موجودة ناقصة قوالب، وبعد العلامة لا يُحيا قالب
            // حذفه الأدمن لاحقاً. العلامة تُختم فقط بعد التأكد أن
            // كل الأكواد الافتراضية موجودة، فانقطاع البذر يعاد.
            $seeded = false;
            try {
                if (!class_exists('Setting') && defined('APPROOT')
                    && is_file(APPROOT . '/models/Setting.php')) {
                    require_once APPROOT . '/models/Setting.php';
                }
                $seeded = class_exists('Setting')
                    && Setting::get('ticket_templates_seed_v144', '') === '1';
            } catch (Throwable $e) {
                $seeded = false;
            }
            if (!$seeded) {
                $this->db->query('SELECT code FROM ticket_templates WHERE code IS NOT NULL');
                $existing = [];
                foreach ($this->db->resultSet() ?: [] as $row) $existing[(string)$row->code] = true;
                foreach (self::defaults() as $row) {
                    if (empty($existing[(string)($row['code'] ?? '')])) {
                        try { $this->insert($row); } catch (Throwable $e) { /* تزامن بذر */ }
                    }
                }
                $this->db->query('SELECT code FROM ticket_templates WHERE code IS NOT NULL');
                $existing = [];
                foreach ($this->db->resultSet() ?: [] as $row) $existing[(string)$row->code] = true;
                $complete = true;
                foreach (self::defaults() as $row) {
                    if (empty($existing[(string)($row['code'] ?? '')])) {
                        $complete = false;
                        break;
                    }
                }
                if ($complete && class_exists('Setting')) {
                    try {
                        (new Setting())->setMany(['ticket_templates_seed_v144' => '1']);
                    } catch (Throwable $e) { /* يعاد الفحص بالطلب التالي */ }
                }
            }
            // إعادة تسمية «الحاسوب» إلى «الحاسب» بالقالب الافتراضي المزروع
            // سابقاً: التحديث على النص الافتراضي القديم حرفياً بس، فأي قالب
            // عدّله الأدمن بنفسه ما يُمس.
            try {
                $this->db->query("UPDATE ticket_templates SET
                    name_ar = IF(name_ar = 'الحاسوب لا يعمل', 'الحاسب لا يعمل', name_ar),
                    subject_ar = IF(subject_ar = 'الحاسوب لا يعمل', 'الحاسب لا يعمل', subject_ar),
                    description_ar = IF(description_ar = 'الحاسوب لا يعمل عند التشغيل. يُرجى التحقق من مصدر الطاقة والجهاز.',
                        'الحاسب لا يعمل عند التشغيل. يُرجى التحقق من مصدر الطاقة والجهاز.', description_ar)
                    WHERE code = 'computer_wont_start'");
                $this->db->execute();
            } catch (Throwable $e) { /* التسمية ما توقف القوالب */ }
            $this->ready = true;
            self::$readyStatic = true;
            return true;
        } catch (Throwable $e) {
            error_log('[TicketTemplate ensureTable] ' . $e->getMessage());
            return false;
        }
    }

    public static function defaults(): array
    {
        return [
            ['code'=>'projector','icon'=>'bi-projector','priority'=>'High','department'=>'classrooms','sort_order'=>10,
             'name_ar'=>'جهاز العرض لا يعمل','name_en'=>'Projector not working',
             'subject_ar'=>'جهاز العرض لا يعمل','subject_en'=>'Projector not working',
             'description_ar'=>'جهاز العرض لا يعمل. يُرجى التحقق من مصدر الطاقة والتوصيلات وإعدادات العرض.',
             'description_en'=>'The projector is not working. Please check the power source, connections, and display settings.'],
            ['code'=>'no_internet','icon'=>'bi-wifi-off','priority'=>'High','department'=>'computer_labs','sort_order'=>20,
             'name_ar'=>'لا يوجد اتصال بالإنترنت','name_en'=>'No internet connection',
             'subject_ar'=>'لا يوجد اتصال بالإنترنت','subject_en'=>'No internet connection',
             'description_ar'=>'لا يوجد اتصال بالإنترنت في المكان. يُرجى التحقق من نقطة الشبكة والتوصيلات.',
             'description_en'=>'There is no internet connection in this place. Please check the network point and connections.'],
            ['code'=>'computer_wont_start','icon'=>'bi-pc-display','priority'=>'High','department'=>'computer_labs','sort_order'=>30,
             'name_ar'=>'الحاسب لا يعمل','name_en'=>'Computer will not start',
             'subject_ar'=>'الحاسب لا يعمل','subject_en'=>'Computer will not start',
             'description_ar'=>'الحاسب لا يعمل عند التشغيل. يُرجى التحقق من مصدر الطاقة والجهاز.',
             'description_en'=>'The computer will not start. Please check the power source and the device.'],
            ['code'=>'printer','icon'=>'bi-printer','priority'=>'Medium','department'=>'copiers','sort_order'=>40,
             'name_ar'=>'توجد مشكلة في الطابعة','name_en'=>'Printer problem',
             'subject_ar'=>'توجد مشكلة في الطابعة','subject_en'=>'Printer problem',
             'description_ar'=>'توجد مشكلة في الطابعة وتمنع الطباعة. يُرجى التحقق من الطابعة والاتصال بها.',
             'description_en'=>'There is a printer problem preventing printing. Please check the printer and its connection.'],
            ['code'=>'smart_board','icon'=>'bi-easel2','priority'=>'High','department'=>'classrooms','sort_order'=>50,
             'name_ar'=>'السبورة الذكية لا تعمل','name_en'=>'Smart board not working',
             'subject_ar'=>'السبورة الذكية لا تعمل','subject_en'=>'Smart board not working',
             'description_ar'=>'السبورة الذكية لا تعمل أو لا تستجيب للمس. يُرجى التحقق من التشغيل والتوصيلات.',
             'description_en'=>'The smart board is not working or does not respond to touch. Please check its power and connections.'],
            ['code'=>'software_install','icon'=>'bi-window-stack','priority'=>'Medium','department'=>'computer_labs','sort_order'=>60,
             'name_ar'=>'طلب تثبيت برنامج','name_en'=>'Software installation request',
             'subject_ar'=>'طلب تثبيت برنامج','subject_en'=>'Software installation request',
             'description_ar'=>'يُرجى تثبيت البرنامج المطلوب. اسم البرنامج: ',
             'description_en'=>'Please install the required software. Software name: '],
            ['code'=>'air_conditioning','icon'=>'bi-snow','priority'=>'Medium','department'=>'maintenance','sort_order'=>70,
             'name_ar'=>'التكييف لا يعمل','name_en'=>'Air conditioning not working',
             'subject_ar'=>'التكييف لا يعمل','subject_en'=>'Air conditioning not working',
             'description_ar'=>'التكييف لا يعمل أو التبريد غير كافٍ. يُرجى التحقق من وحدة التكييف.',
             'description_en'=>'The air conditioning is not working or cooling is insufficient. Please check the unit.'],
            ['code'=>'lighting','icon'=>'bi-lightbulb','priority'=>'Medium','department'=>'maintenance','sort_order'=>80,
             'name_ar'=>'الإضاءة لا تعمل','name_en'=>'Lighting not working',
             'subject_ar'=>'الإضاءة لا تعمل','subject_en'=>'Lighting not working',
             'description_ar'=>'الإضاءة لا تعمل في المكان. يُرجى التحقق من وحدات الإضاءة والتوصيلات الكهربائية.',
             'description_en'=>'The lighting is not working in this place. Please check the light fixtures and electrical connections.'],
            // قوالب مضافة بمرحلة V144 (تُبذر مرة واحدة بالعلامة أعلاه،
            // ولا تظهر بمسار QR حتى يبقى كما هو)
            ['code'=>'classroom_sound','icon'=>'bi-volume-off','priority'=>'High','department'=>'classrooms','sort_order'=>15,'show_in_qr'=>0,
             'name_ar'=>'لا يوجد صوت في القاعة','name_en'=>'No sound in the classroom',
             'subject_ar'=>'لا يوجد صوت في القاعة','subject_en'=>'No sound in the classroom',
             'description_ar'=>'لا يوجد صوت في القاعة. يُرجى التحقق من السماعات ومصدر الصوت والتوصيلات وإعدادات التشغيل.',
             'description_en'=>'There is no sound in the classroom. Please check the speakers, audio source, connections, and playback settings.'],
            ['code'=>'classroom_computer','icon'=>'bi-pc-display','priority'=>'High','department'=>'classrooms','sort_order'=>16,'show_in_qr'=>0,
             'name_ar'=>'حاسب الفصل لا يعمل','name_en'=>'Classroom computer not working',
             'subject_ar'=>'حاسب الفصل لا يعمل','subject_en'=>'Classroom computer not working',
             'description_ar'=>'حاسب الفصل لا يعمل أو لا يعرض على الشاشة. يُرجى التحقق من التشغيل والتوصيلات.',
             'description_en'=>'The classroom computer is not working or does not display. Please check power and connections.'],
            ['code'=>'copier_toner_empty','icon'=>'bi-droplet-half','priority'=>'Medium','department'=>'copiers','sort_order'=>45,'show_in_qr'=>0,
             'name_ar'=>'نفاد حبر آلة التصوير','name_en'=>'Copier toner empty',
             'subject_ar'=>'نفاد حبر آلة التصوير','subject_en'=>'Copier toner empty',
             'description_ar'=>'نفد حبر آلة التصوير وتوقفت الطباعة أو النسخ. يُرجى استبدال عبوة الحبر.',
             'description_en'=>'The copier toner is empty and printing or copying has stopped. Please replace the toner cartridge.'],
            ['code'=>'copier_fault','icon'=>'bi-printer','priority'=>'High','department'=>'copiers','sort_order'=>46,'show_in_qr'=>0,
             'name_ar'=>'عطل في آلة التصوير','name_en'=>'Copier fault',
             'subject_ar'=>'عطل في آلة التصوير','subject_en'=>'Copier fault',
             'description_ar'=>'توجد مشكلة في آلة التصوير تمنع النسخ أو الطباعة. يُرجى التحقق من الآلة ورسالة الخطأ الظاهرة عليها.',
             'description_en'=>'There is a copier fault preventing copying or printing. Please check the machine and the error message shown on it.'],
            ['code'=>'electricity_fault','icon'=>'bi-lightning-charge','priority'=>'High','department'=>'maintenance','sort_order'=>85,'show_in_qr'=>0,
             'name_ar'=>'مشكلة كهرباء','name_en'=>'Electrical problem',
             'subject_ar'=>'مشكلة كهرباء في المكان','subject_en'=>'Electrical problem in this place',
             'description_ar'=>'توجد مشكلة كهرباء في المكان (انقطاع أو قابس أو قاطع). يُرجى التحقق وإصلاحها.',
             'description_en'=>'There is an electrical problem in this place (outage, socket, or breaker). Please check and fix it.'],
            ['code'=>'furniture_damage','icon'=>'bi-chair','priority'=>'Medium','department'=>'maintenance','sort_order'=>86,'show_in_qr'=>0,
             'name_ar'=>'تلف أثاث','name_en'=>'Damaged furniture',
             'subject_ar'=>'تلف في أثاث المكان','subject_en'=>'Damaged furniture in this place',
             'description_ar'=>'يوجد تلف في أثاث المكان يحتاج إصلاحاً أو استبدالاً. نوع الأثاث وموقعه: ',
             'description_en'=>'There is damaged furniture in this place that needs repair or replacement. Furniture type and location: '],
            ['code'=>'lab_device_safety','icon'=>'bi-shield-exclamation','priority'=>'High','department'=>'science_labs','sort_order'=>90,'show_in_qr'=>0,
             'name_ar'=>'عطل جهاز مختبر أو ملاحظة سلامة','name_en'=>'Lab device fault or safety issue',
             'subject_ar'=>'عطل جهاز مختبر أو ملاحظة سلامة','subject_en'=>'Lab device fault or safety issue',
             'description_ar'=>'يوجد عطل في جهاز مختبر أو ملاحظة سلامة تحتاج معالجة. اسم الجهاز أو الملاحظة: ',
             'description_en'=>'There is a lab device fault or a safety issue that needs attention. Device name or issue: '],
        ];
    }

    private function insert(array $row): bool
    {
        $this->db->query('INSERT INTO ticket_templates
            (code,name_ar,name_en,subject_ar,subject_en,description_ar,description_en,
             priority,department,icon,sort_order,is_enabled,show_in_qr)
            VALUES (:code,:name_ar,:name_en,:subject_ar,:subject_en,:description_ar,:description_en,
             :priority,:department,:icon,:sort_order,:is_enabled,:show_in_qr)');
        foreach (['code','name_ar','name_en','subject_ar','subject_en','description_ar','description_en',
                  'priority','department','icon'] as $key) {
            $this->db->bind(':' . $key, $row[$key] ?? null);
        }
        $this->db->bind(':sort_order', (int)($row['sort_order'] ?? 0));
        $this->db->bind(':is_enabled', !empty($row['is_enabled']) || !isset($row['is_enabled']) ? 1 : 0);
        $this->db->bind(':show_in_qr', !empty($row['show_in_qr']) || !isset($row['show_in_qr']) ? 1 : 0);
        return (bool)$this->db->execute();
    }

    public function all(bool $enabledOnly = false, bool $qrOnly = false): array
    {
        if (!$this->ensureTable()) return [];
        try {
            $where = [];
            if ($enabledOnly) $where[] = 'is_enabled = 1';
            if ($qrOnly) $where[] = 'show_in_qr = 1';
            $this->db->query('SELECT * FROM ticket_templates'
                . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
                . ' ORDER BY sort_order ASC, id ASC');
            return array_map(fn($row) => $this->decorate($row), $this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            error_log('[TicketTemplate all] ' . $e->getMessage());
            return [];
        }
    }

    public function find(int $id, bool $enabledOnly = false): ?object
    {
        if ($id <= 0 || !$this->ensureTable()) return null;
        try {
            $this->db->query('SELECT * FROM ticket_templates WHERE id = :id'
                . ($enabledOnly ? ' AND is_enabled = 1' : '') . ' LIMIT 1');
            $this->db->bind(':id', $id);
            $row = $this->db->single();
            return $row ? $this->decorate($row) : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function save(array $data, int $id = 0): bool
    {
        if (!$this->ensureTable()) return false;
        $data = self::clean($data);
        if ($data === null) return false;
        try {
            if ($id > 0) {
                if (!$this->find($id)) return false;
                $this->db->query('UPDATE ticket_templates SET
                    name_ar=:name_ar,name_en=:name_en,subject_ar=:subject_ar,subject_en=:subject_en,
                    description_ar=:description_ar,description_en=:description_en,priority=:priority,
                    department=:department,icon=:icon,sort_order=:sort_order,
                    is_enabled=:is_enabled,show_in_qr=:show_in_qr
                    WHERE id=:id');
                $this->db->bind(':id', $id);
            } else {
                $data['code'] = null;
                return $this->insert($data);
            }
            foreach (['name_ar','name_en','subject_ar','subject_en','description_ar','description_en',
                      'priority','department','icon'] as $key) {
                $this->db->bind(':' . $key, $data[$key]);
            }
            $this->db->bind(':sort_order', $data['sort_order']);
            $this->db->bind(':is_enabled', $data['is_enabled']);
            $this->db->bind(':show_in_qr', $data['show_in_qr']);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[TicketTemplate save] ' . $e->getMessage());
            return false;
        }
    }

    public function setEnabled(int $id, bool $enabled): bool
    {
        if ($id <= 0 || !$this->ensureTable() || !$this->find($id)) return false;
        try {
            $this->db->query('UPDATE ticket_templates SET is_enabled = :enabled WHERE id = :id');
            $this->db->bind(':enabled', $enabled ? 1 : 0);
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function clean(array $data): ?array
    {
        $clean = [
            'name_ar' => mb_substr(trim((string)($data['name_ar'] ?? '')), 0, 120),
            'name_en' => mb_substr(trim((string)($data['name_en'] ?? '')), 0, 120),
            'subject_ar' => mb_substr(trim((string)($data['subject_ar'] ?? '')), 0, 190),
            'subject_en' => mb_substr(trim((string)($data['subject_en'] ?? '')), 0, 190),
            'description_ar' => mb_substr(trim((string)($data['description_ar'] ?? '')), 0, 2000),
            'description_en' => mb_substr(trim((string)($data['description_en'] ?? '')), 0, 2000),
            'priority' => in_array((string)($data['priority'] ?? ''), self::PRIORITIES, true)
                ? (string)$data['priority'] : 'Medium',
            'department' => trim((string)($data['department'] ?? '')) === '' ? ''
                : (function_exists('mapTicketDepartmentCode')
                    ? mapTicketDepartmentCode(trim((string)$data['department']))
                    : mb_substr(trim((string)$data['department']), 0, 60)),
            'icon' => in_array((string)($data['icon'] ?? ''), self::ICONS, true)
                ? (string)$data['icon'] : 'bi-tools',
            'sort_order' => max(-9999, min(9999, (int)($data['sort_order'] ?? 0))),
            'is_enabled' => !empty($data['is_enabled']) ? 1 : 0,
            'show_in_qr' => !empty($data['show_in_qr']) ? 1 : 0,
        ];
        if ($clean['name_ar'] === '' && $clean['name_en'] === '') return null;
        if ($clean['subject_ar'] === '' && $clean['subject_en'] === '') return null;
        if ($clean['description_ar'] === '' && $clean['description_en'] === '') return null;
        // قسم فارغ = قالب عام يظهر لكل الأقسام
        foreach ([['name_ar','name_en'],['subject_ar','subject_en'],['description_ar','description_en']] as [$ar,$en]) {
            if ($clean[$ar] === '') $clean[$ar] = $clean[$en];
            if ($clean[$en] === '') $clean[$en] = $clean[$ar];
        }
        return $clean;
    }

    private function decorate($row): object
    {
        $lang = function_exists('currentLang') ? currentLang() : 'ar';
        $suffix = $lang === 'en' ? '_en' : '_ar';
        $fallback = $lang === 'en' ? '_ar' : '_en';
        foreach (['name','subject','description'] as $field) {
            $value = trim((string)($row->{$field . $suffix} ?? ''));
            $row->{$field} = $value !== '' ? $value : trim((string)($row->{$field . $fallback} ?? ''));
        }
        $row->is_enabled = (int)($row->is_enabled ?? 0);
        $row->show_in_qr = (int)($row->show_in_qr ?? 0);
        if (!in_array((string)($row->icon ?? ''), self::ICONS, true)) $row->icon = 'bi-tools';
        if (!in_array((string)($row->priority ?? ''), self::PRIORITIES, true)) $row->priority = 'Medium';
        // قالب قديم بقسم ملغي يُعرض ويعمل تحت قسمه الجديد؛ العام يبقى عاماً.
        // التكييف/الإضاءة الافتراضيان تحت الصيانة حتى لو حُفظا عامين قبلها.
        $dept = trim((string)($row->department ?? ''));
        $byCode = ['projector' => 'classrooms', 'smart_board' => 'classrooms',
            'classroom_sound' => 'classrooms', 'classroom_computer' => 'classrooms',
            'printer' => 'copiers', 'copier_toner_empty' => 'copiers', 'copier_fault' => 'copiers',
            'air_conditioning' => 'maintenance', 'lighting' => 'maintenance',
            'electricity_fault' => 'maintenance', 'furniture_damage' => 'maintenance',
            'lab_device_safety' => 'science_labs'];
        if ($dept === '') {
            // قسم فارغ: الافتراضي من كود القالب (تكييف/إضاءة صيانة)
            $row->department = $byCode[(string)($row->code ?? '')] ?? '';
        } elseif (function_exists('mapTicketDepartmentCode')) {
            // قسم عدّله المسؤول يُحترم، لا يُفرض عليه افتراضي الكود
            $row->department = mapTicketDepartmentCode($dept, null,
                (string)($row->name_ar ?? '') . ' ' . (string)($row->subject_ar ?? ''));
        }
        return $row;
    }
}
