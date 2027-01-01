<?php

/** قوالب وصف حل المشكلة أو الإجراء المتبع، قابلة للإدارة من الإعدادات. */
class SolutionTemplate
{
    private $db;
    private bool $ready = false;
    private static bool $readyStatic = false;

    public function __construct()
    {
        $this->db = new Database();
    }

    private function ensureTable(): bool
    {
        if ($this->ready || self::$readyStatic) { $this->ready = true; return true; }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `solution_templates` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `code` VARCHAR(60) NULL,
                `name_ar` VARCHAR(120) NOT NULL,
                `name_en` VARCHAR(120) NOT NULL DEFAULT '',
                `body_ar` TEXT NOT NULL,
                `body_en` TEXT NOT NULL,
                `department` VARCHAR(60) NOT NULL DEFAULT '',
                `sort_order` INT NOT NULL DEFAULT 0,
                `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_solution_template_code` (`code`),
                KEY `idx_solution_template_enabled_sort` (`is_enabled`, `sort_order`, `id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->execute();
            // بذر الافتراضيات مرة واحدة بعلامة إعداد: بعد العلامة لا يُحيا
            // قالب حذفه أو عطّله المسؤول، والعلامة تُختم فقط بعد التأكد
            // أن كل الأكواد الافتراضية موجودة، فانقطاع البذر يعاد.
            $seeded = false;
            try {
                if (!class_exists('Setting') && defined('APPROOT')
                    && is_file(APPROOT . '/models/Setting.php')) {
                    require_once APPROOT . '/models/Setting.php';
                }
                $seeded = class_exists('Setting')
                    && Setting::get('solution_templates_seed_v149', '') === '1';
            } catch (Throwable $e) {
                $seeded = false;
            }
            if (!$seeded) {
                $this->db->query('SELECT code FROM solution_templates WHERE code IS NOT NULL');
                $existing = [];
                foreach ($this->db->resultSet() ?: [] as $row) $existing[(string)$row->code] = true;
                foreach (self::defaults() as $row) {
                    if (empty($existing[(string)($row['code'] ?? '')])) {
                        try { $this->insert($row); } catch (Throwable $e) { /* تزامن بذر */ }
                    }
                }
                $this->db->query('SELECT code FROM solution_templates WHERE code IS NOT NULL');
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
                        (new Setting())->setMany(['solution_templates_seed_v149' => '1']);
                    } catch (Throwable $e) { /* يعاد الفحص بالطلب التالي */ }
                }
            }
            $this->ready = true;
            self::$readyStatic = true;
            return true;
        } catch (Throwable $e) {
            error_log('[SolutionTemplate ensureTable] ' . $e->getMessage());
            return false;
        }
    }

    public static function defaults(): array
    {
        return [
            // عام — كل الأقسام
            ['code'=>'general_checked_ok','department'=>'','sort_order'=>10,
             'name_ar'=>'تم الفحص وعاد للعمل','name_en'=>'Checked and working again',
             'body_ar'=>'تمت معاينة المكان وفحص الجهاز والتوصيلات، ومعالجة سبب المشكلة، والتأكد من عودة الخدمة للعمل بشكل طبيعي بحضور المستفيد.',
             'body_en'=>'The place was inspected, the device and connections were checked, the cause was fixed, and the service was confirmed working normally with the beneficiary present.'],
            ['code'=>'general_replaced','department'=>'','sort_order'=>20,
             'name_ar'=>'تم الاستبدال بجهاز بديل','name_en'=>'Replaced with a spare device',
             'body_ar'=>'تعذر إصلاح الجهاز في الموقع، فتم استبداله بجهاز بديل يعمل، والتأكد من تشغيل الخدمة، وتسجيل الجهاز المتعطل للمتابعة.',
             'body_en'=>'The device could not be repaired on site, so it was replaced with a working spare, the service was confirmed, and the faulty device was recorded for follow-up.'],
            ['code'=>'general_escalated_vendor','department'=>'','sort_order'=>30,
             'name_ar'=>'يحتاج صيانة خارجية أو قطع غيار','name_en'=>'Needs external repair or spare parts',
             'body_ar'=>'تم فحص الجهاز وتحديد العطل، وتبيّن أنه يحتاج إلى قطعة غيار أو صيانة خارجية. تم توثيق الحالة ورفعها للجهة المختصة، وإبلاغ المستفيد بالإجراء المتبع.',
             'body_en'=>'The device was checked and the fault identified; it needs a spare part or external repair. The case was documented, raised to the concerned party, and the beneficiary was informed of the procedure.'],
            // الفصول الدراسية
            ['code'=>'classroom_projector','department'=>'classrooms','sort_order'=>110,
             'name_ar'=>'إصلاح جهاز العرض','name_en'=>'Projector repaired',
             'body_ar'=>'تم فحص جهاز العرض ومصدر الطاقة والتوصيلات وإعدادات الإدخال، ومعالجة المشكلة، وتجربة العرض من حاسب الفصل والتأكد من وضوح الصورة.',
             'body_en'=>'The projector, power source, connections and input settings were checked, the problem was fixed, and projection from the classroom computer was tested for a clear picture.'],
            ['code'=>'classroom_sound','department'=>'classrooms','sort_order'=>120,
             'name_ar'=>'إصلاح صوت القاعة','name_en'=>'Classroom sound repaired',
             'body_ar'=>'تم فحص السماعات ومصدر الصوت والتوصيلات وإعدادات التشغيل، ومعالجة المشكلة، وتجربة الصوت في القاعة والتأكد من وضوحه.',
             'body_en'=>'The speakers, audio source, connections and playback settings were checked, the problem was fixed, and the classroom sound was tested for clarity.'],
            ['code'=>'classroom_computer','department'=>'classrooms','sort_order'=>130,
             'name_ar'=>'إصلاح حاسب الفصل','name_en'=>'Classroom computer repaired',
             'body_ar'=>'تم فحص حاسب الفصل والتوصيلات مع الشاشة وجهاز العرض، ومعالجة المشكلة، والتأكد من تشغيل الحاسب وعرضه بشكل طبيعي.',
             'body_en'=>'The classroom computer and its connections to the screen and projector were checked, the problem was fixed, and normal start-up and display were confirmed.'],
            // معامل الحاسب الآلي
            ['code'=>'computer_labs_network','department'=>'computer_labs','sort_order'=>210,
             'name_ar'=>'إصلاح اتصال الشبكة','name_en'=>'Network connection repaired',
             'body_ar'=>'تم فحص نقطة الشبكة والكابل وإعدادات الاتصال في الأجهزة المتأثرة، ومعالجة سبب الانقطاع، والتأكد من عودة الاتصال بالإنترنت والشبكة الداخلية.',
             'body_en'=>'The network point, cable and connection settings on the affected devices were checked, the cause of the outage was fixed, and internet and internal network access were confirmed.'],
            ['code'=>'computer_labs_device','department'=>'computer_labs','sort_order'=>220,
             'name_ar'=>'إصلاح جهاز معمل','name_en'=>'Lab device repaired',
             'body_ar'=>'تم فحص الجهاز ومصدر الطاقة ومكوناته، ومعالجة المشكلة، وتشغيل الجهاز والتأكد من دخوله النظام وعمله بشكل طبيعي.',
             'body_en'=>'The device, power source and components were checked, the problem was fixed, and the device was started and confirmed signing in and working normally.'],
            ['code'=>'computer_labs_software','department'=>'computer_labs','sort_order'=>230,
             'name_ar'=>'تثبيت أو تحديث البرامج','name_en'=>'Software installed or updated',
             'body_ar'=>'تم تثبيت البرنامج المطلوب أو تحديثه على أجهزة المعمل، وتجربة تشغيله والتأكد من جاهزيته للاستخدام.',
             'body_en'=>'The required software was installed or updated on the lab devices, tested, and confirmed ready for use.'],
            // آلات التصوير
            ['code'=>'copiers_toner','department'=>'copiers','sort_order'=>310,
             'name_ar'=>'استبدال عبوة الحبر','name_en'=>'Toner cartridge replaced',
             'body_ar'=>'تم استبدال عبوة الحبر الفارغة بعبوة جديدة، وتجربة الطباعة والنسخ والتأكد من وضوح المخرجات وعدم وجود رسائل خطأ.',
             'body_en'=>'The empty toner cartridge was replaced with a new one, printing and copying were tested, and clear output with no error messages was confirmed.'],
            ['code'=>'copiers_jam','department'=>'copiers','sort_order'=>320,
             'name_ar'=>'إزالة انحشار الورق وتنظيف الآلة','name_en'=>'Paper jam cleared and machine cleaned',
             'body_ar'=>'تمت إزالة الورق المنحشر وفحص مسار الورق والبكرات وتنظيفها، وتجربة النسخ والطباعة والتأكد من عمل الآلة بشكل طبيعي.',
             'body_en'=>'The jammed paper was removed, the paper path and rollers were checked and cleaned, and copying and printing were tested to confirm normal operation.'],
            ['code'=>'copiers_fault','department'=>'copiers','sort_order'=>330,
             'name_ar'=>'إصلاح عطل آلة التصوير','name_en'=>'Copier fault repaired',
             'body_ar'=>'تم فحص آلة التصوير ورسالة الخطأ الظاهرة عليها، ومعالجة سبب العطل، وتجربة النسخ والطباعة والتأكد من عودة الآلة للخدمة.',
             'body_en'=>'The copier and its displayed error message were checked, the cause of the fault was fixed, and copying and printing were tested to confirm the machine is back in service.'],
            // المعامل والمختبرات
            ['code'=>'science_labs_device','department'=>'science_labs','sort_order'=>410,
             'name_ar'=>'إصلاح جهاز مختبر','name_en'=>'Lab device repaired',
             'body_ar'=>'تم فحص جهاز المختبر والتوصيلات وإعدادات التشغيل، ومعالجة المشكلة، وتجربة الجهاز والتأكد من عمله وفق متطلبات السلامة.',
             'body_en'=>'The lab device, connections and operating settings were checked, the problem was fixed, and the device was tested to confirm it works within safety requirements.'],
            ['code'=>'science_labs_safety','department'=>'science_labs','sort_order'=>420,
             'name_ar'=>'معالجة ملاحظة سلامة','name_en'=>'Safety issue addressed',
             'body_ar'=>'تمت معاينة ملاحظة السلامة في المختبر ومعالجتها وإزالة مصدر الخطر، والتأكد من سلامة المكان وجاهزيته للاستخدام.',
             'body_en'=>'The safety issue in the lab was inspected and addressed, the hazard was removed, and the place was confirmed safe and ready for use.'],
            // الصيانة
            ['code'=>'maintenance_ac','department'=>'maintenance','sort_order'=>510,
             'name_ar'=>'إصلاح التكييف','name_en'=>'Air conditioning repaired',
             'body_ar'=>'تم فحص وحدة التكييف والفلاتر ودرجة التبريد، ومعالجة المشكلة، والتأكد من عمل التكييف ووصول التبريد للمكان بشكل طبيعي.',
             'body_en'=>'The air conditioning unit, filters and cooling were checked, the problem was fixed, and normal cooling of the place was confirmed.'],
            ['code'=>'maintenance_lighting','department'=>'maintenance','sort_order'=>520,
             'name_ar'=>'إصلاح الإضاءة','name_en'=>'Lighting repaired',
             'body_ar'=>'تم فحص وحدات الإضاءة والتوصيلات الكهربائية، واستبدال التالف منها أو إصلاحه، والتأكد من عمل الإضاءة في المكان كاملاً.',
             'body_en'=>'The light fixtures and electrical connections were checked, faulty units were replaced or repaired, and full lighting of the place was confirmed.'],
            ['code'=>'maintenance_electricity','department'=>'maintenance','sort_order'=>530,
             'name_ar'=>'إصلاح مشكلة كهرباء','name_en'=>'Electrical problem repaired',
             'body_ar'=>'تم فحص مصدر الكهرباء والقواطع والقوابس في المكان، ومعالجة سبب المشكلة، والتأكد من سلامة التوصيلات وعودة التيار بشكل طبيعي.',
             'body_en'=>'The power source, breakers and sockets in the place were checked, the cause was fixed, and safe connections with normal power restored were confirmed.'],
            ['code'=>'maintenance_furniture','department'=>'maintenance','sort_order'=>540,
             'name_ar'=>'إصلاح أو استبدال أثاث','name_en'=>'Furniture repaired or replaced',
             'body_ar'=>'تم فحص الأثاث التالف وإصلاحه أو استبداله ببديل سليم، والتأكد من سلامته وجاهزية المكان للاستخدام.',
             'body_en'=>'The damaged furniture was checked and repaired or replaced with a sound alternative, and its safety and the readiness of the place were confirmed.'],
        ];
    }

    private function insert(array $row): bool
    {
        $this->db->query('INSERT INTO solution_templates
            (code,name_ar,name_en,body_ar,body_en,department,sort_order,is_enabled)
            VALUES (:code,:name_ar,:name_en,:body_ar,:body_en,:department,:sort_order,:is_enabled)');
        foreach (['code','name_ar','name_en','body_ar','body_en','department'] as $key) {
            $this->db->bind(':' . $key, $row[$key] ?? null);
        }
        $this->db->bind(':sort_order', (int)($row['sort_order'] ?? 0));
        $this->db->bind(':is_enabled', !empty($row['is_enabled']) || !isset($row['is_enabled']) ? 1 : 0);
        return (bool)$this->db->execute();
    }

    public function all(bool $enabledOnly = false): array
    {
        if (!$this->ensureTable()) return [];
        try {
            $this->db->query('SELECT * FROM solution_templates'
                . ($enabledOnly ? ' WHERE is_enabled = 1' : '')
                . ' ORDER BY sort_order ASC, id ASC');
            return array_map(fn($row) => $this->decorate($row), $this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            error_log('[SolutionTemplate all] ' . $e->getMessage());
            return [];
        }
    }

    /** قوالب قسم البلاغ + العامة، لمنتقي وصف الحل بصفحة البلاغ. */
    public function forDepartment(string $department): array
    {
        $dept = function_exists('mapTicketDepartmentCode')
            ? mapTicketDepartmentCode($department) : trim($department);
        return array_values(array_filter($this->all(true), static function ($row) use ($dept) {
            $rowDept = trim((string)($row->department ?? ''));
            return $rowDept === '' || $rowDept === $dept;
        }));
    }

    public function find(int $id): ?object
    {
        if ($id <= 0 || !$this->ensureTable()) return null;
        try {
            $this->db->query('SELECT * FROM solution_templates WHERE id = :id LIMIT 1');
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
                $this->db->query('UPDATE solution_templates SET
                    name_ar=:name_ar,name_en=:name_en,body_ar=:body_ar,body_en=:body_en,
                    department=:department,sort_order=:sort_order,is_enabled=:is_enabled
                    WHERE id=:id');
                $this->db->bind(':id', $id);
            } else {
                $data['code'] = null;
                return $this->insert($data);
            }
            foreach (['name_ar','name_en','body_ar','body_en','department'] as $key) {
                $this->db->bind(':' . $key, $data[$key]);
            }
            $this->db->bind(':sort_order', $data['sort_order']);
            $this->db->bind(':is_enabled', $data['is_enabled']);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[SolutionTemplate save] ' . $e->getMessage());
            return false;
        }
    }

    public function setEnabled(int $id, bool $enabled): bool
    {
        if ($id <= 0 || !$this->ensureTable() || !$this->find($id)) return false;
        try {
            $this->db->query('UPDATE solution_templates SET is_enabled = :enabled WHERE id = :id');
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
            'body_ar' => mb_substr(trim((string)($data['body_ar'] ?? '')), 0, 2000),
            'body_en' => mb_substr(trim((string)($data['body_en'] ?? '')), 0, 2000),
            'department' => trim((string)($data['department'] ?? '')) === '' ? ''
                : (function_exists('mapTicketDepartmentCode')
                    ? mapTicketDepartmentCode(trim((string)$data['department']))
                    : mb_substr(trim((string)$data['department']), 0, 60)),
            'sort_order' => max(-9999, min(9999, (int)($data['sort_order'] ?? 0))),
            'is_enabled' => !empty($data['is_enabled']) ? 1 : 0,
        ];
        if ($clean['name_ar'] === '' && $clean['name_en'] === '') return null;
        if ($clean['body_ar'] === '' && $clean['body_en'] === '') return null;
        foreach ([['name_ar','name_en'],['body_ar','body_en']] as [$ar,$en]) {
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
        foreach (['name','body'] as $field) {
            $value = trim((string)($row->{$field . $suffix} ?? ''));
            $row->{$field} = $value !== '' ? $value : trim((string)($row->{$field . $fallback} ?? ''));
        }
        $row->is_enabled = (int)($row->is_enabled ?? 0);
        $dept = trim((string)($row->department ?? ''));
        if ($dept !== '' && function_exists('mapTicketDepartmentCode')) {
            $row->department = mapTicketDepartmentCode($dept);
        }
        return $row;
    }
}
