<?php
// لوحة إدارة برابط سري بدون تسجيل دخول: أرقام مجمعة للقراءة بس.
// الرابط نفسه هو كلمة السر: يُحفظ SHA-256 له بالإعدادات، والمقارنة
// بوقت ثابت، وأي رابط غلط/مطفأ/ملغي يرجع 404 عادي بدون تفاصيل.
// ما تطلع أسماء موظفين ولا جوالات ولا مواضيع/وصف بلاغات أبداً.

class MgmtController extends Controller
{
    private $db;

    public function __construct()
    {
        // بدون requireLogin عمداً: الدخول بالرابط السري بس.
        // الاتصال كسول حتى يرجع الرابط الغلط 404 حتى لو قاعدة
        // البيانات متعثرة، بدل رسالة خطأ تكشف حالة النظام.
        try {
            $this->db = new Database();
        } catch (Throwable $e) {
            $this->db = null;
        }
    }

    public function index(string $token = ''): void
    {
        if ($token === '') {
            $token = trim((string)($_GET['k'] ?? ''));
        }
        $this->securityHeaders();

        $settings = [];
        try {
            $settings = (new Setting())->all();
        } catch (Throwable $e) {
            $settings = [];
        }
        $enabled = (string)($settings['mgmt_link_enabled'] ?? '0') === '1';
        $storedHash = trim((string)($settings['mgmt_link_token_hash'] ?? ''));
        $tokenOk = $enabled
            && $storedHash !== ''
            && preg_match('/^[A-Za-z0-9_-]{32,128}$/', $token) === 1
            && hash_equals($storedHash, hash('sha256', $token));
        // حد المعدل بعد فحص الرمز: الرابط الصحيح حدّه واسع لأن
        // موظفي الجامعة يطلعون من IP واحد مشترك وكل تبويب يحدّث
        // 12 مرة/ساعة، والتخمين برمز غلط حدّه صارم لحاله فما
        // يخنق الرابط الصحيح ولا العكس.
        if (function_exists('rateLimitHit')) {
            $ip = function_exists('rateLimitClientIp') ? rateLimitClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
            $rate = $tokenOk
                ? rateLimitHit('mgmt_link_valid', 'ip:' . $ip, 1200, 3600)
                : rateLimitHit('mgmt_link_invalid', 'ip:' . $ip, 60, 3600);
            if (empty($rate['allowed'])) {
                header('Retry-After: ' . max(1, (int)($rate['retry_after'] ?? 60)));
                $this->plain404(429);
                return;
            }
        }
        if (!$tokenOk) {
            $this->plain404(404);
            return;
        }

        $lang = (($_GET['lang'] ?? 'ar') === 'en') ? 'en' : 'ar';
        $stats = $this->aggregates($settings, $lang);

        $siteName = trim((string)($settings[$lang === 'en' ? 'site_name_en' : 'site_name_ar'] ?? ''));
        if ($siteName === '') {
            $siteName = $lang === 'en' ? 'Rafd' : 'رِفد';
        }
        $orgName = trim((string)($settings[$lang === 'en' ? 'org_name_en' : 'org_name_ar'] ?? ''));
        $strings = function_exists('langStrings') ? langStrings($lang) : [];
        if ($orgName === '') {
            $orgName = (string)($strings['reports_department'] ?? '');
        }
        $logoUrl = function_exists('brandLogoUrl') ? brandLogoUrl() : null;

        // رابط تبديل اللغة يبقي الرمز مثل ما هو (مسار أو ?k=)
        $other = $lang === 'en' ? 'ar' : 'en';
        $langUrl = isset($_GET['k'])
            ? url('mgmt', ['k' => $token, 'lang' => $other])
            : url('mgmt/' . $token, ['lang' => $other]);

        $this->view('mgmt/index', [
            'lang' => $lang,
            'dir' => $lang === 'en' ? 'ltr' : 'rtl',
            'strings' => $strings,
            'site_name' => $siteName,
            'org_name' => $orgName,
            'logo_url' => $logoUrl,
            'lang_url' => $langUrl,
            'updated_at' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Riyadh')))->format('Y-m-d H:i'),
            'stats' => $stats,
        ]);
    }

    private function securityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
    }

    private function plain404(int $code): void
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">'
            . '<meta name="robots" content="noindex,nofollow"><title>404</title></head>'
            . '<body style="font-family:sans-serif;text-align:center;padding:60px 20px;color:#334155">'
            . '<h1 style="font-size:28px;margin:0 0 8px">404</h1>'
            . '<p style="margin:0">الصفحة غير موجودة.</p></body></html>';
    }

    /** استعلام مجمع آمن: أي جدول ناقص يرجع صفر بدل كسر اللوحة */
    private function scalar(string $sql, array $binds = []): int
    {
        if ($this->db === null) {
            return 0;
        }
        try {
            $this->db->query($sql);
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $row = $this->db->single();
            return $row ? (int)($row->cnt ?? 0) : 0;
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function rows(string $sql, array $binds = []): array
    {
        if ($this->db === null) {
            return [];
        }
        try {
            $this->db->query($sql);
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    private function aggregates(array $settings, string $lang): array
    {
        // نفس التعريفات الموحّدة بالموقع كله: مفتوح = مو محلول/مقفل
        // (يشمل المصعّد)، وقرب تخلص = 0 < qty <= min وخلصت لحالها.
        // لوحة الإدارة مجمعة بلا مستخدم، فبلا نطاق مواقع عمداً.
        $openSql = class_exists('Ticket')
            ? Ticket::openStatusSql('status')
            : "LOWER(COALESCE(status, '')) NOT IN ('closed', 'resolved')";
        $spareLowSql = class_exists('SparePart')
            ? SparePart::lowStockSql()
            : '(COALESCE(quantity, 0) > 0 AND quantity <= COALESCE(min_quantity, 0))';
        $spareOutSql = class_exists('SparePart')
            ? SparePart::outOfStockSql()
            : '(COALESCE(quantity, 0) <= 0)';
        $sla = [
            'critical' => max(1, (int)($settings['sla_hours_critical'] ?? 4)),
            'high' => max(1, (int)($settings['sla_hours_high'] ?? ($settings['sla_hours'] ?? 24))),
            'medium' => max(1, (int)($settings['sla_hours_medium'] ?? 72)),
            'low' => max(1, (int)($settings['sla_hours_low'] ?? 168)),
            'default' => max(1, (int)($settings['sla_hours'] ?? 24)),
        ];
        $overdueSql = "({$openSql} AND created_at IS NOT NULL AND created_at < DATE_SUB(NOW(), INTERVAL "
            . "(CASE WHEN LOWER(COALESCE(priority, '')) IN ('critical', 'urgent', 'حرجة', 'عاجلة', 'عالية جداً', 'عالية جدا', 'very high') THEN {$sla['critical']}"
            . " WHEN LOWER(COALESCE(priority, '')) IN ('high', 'عالية') THEN {$sla['high']}"
            . " WHEN LOWER(COALESCE(priority, '')) IN ('medium', 'normal', 'متوسطة') THEN {$sla['medium']}"
            . " WHEN LOWER(COALESCE(priority, '')) IN ('low', 'منخفضة', 'منخفض') THEN {$sla['low']}"
            . " ELSE {$sla['default']} END) HOUR))";

        // عمود النوع ممكن ما يكون موجود بنسخة قديمة: بدونه الكل قاعات
        $hasPlaceType = $this->rows("SHOW COLUMNS FROM classrooms LIKE 'place_type'") !== [];
        $classroomCond = $hasPlaceType
            ? "COALESCE(NULLIF(c.place_type, ''), 'classroom') = 'classroom'" : '1=1';
        $placeCond = $hasPlaceType ? "c.place_type IN ('warehouse', 'office')" : '1=0';
        // جاهزية القاعات: عناصر تجهيز القاعات بس، مو المستودعات/المكاتب
        $roomItems = $this->rows(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN i.status = 'working' THEN 1 ELSE 0 END), 0) AS working,
                    COALESCE(SUM(CASE WHEN i.status = 'needs_maintenance' THEN 1 ELSE 0 END), 0) AS maintenance,
                    COALESCE(SUM(CASE WHEN i.status = 'missing' THEN 1 ELSE 0 END), 0) AS missing,
                    COALESCE(SUM(CASE WHEN i.status = 'damaged' THEN 1 ELSE 0 END), 0) AS damaged
             FROM classroom_items i
             INNER JOIN classrooms c ON c.id = i.classroom_id
             WHERE i.item_type NOT IN ('cleanliness', 'air_conditioning', 'lighting')
               AND {$classroomCond}"
        );
        $placeItems = $this->rows(
            "SELECT COALESCE(SUM(CASE WHEN i.status IN ('needs_maintenance','missing','damaged') THEN 1 ELSE 0 END), 0) AS attention
             FROM classroom_items i
             INNER JOIN classrooms c ON c.id = i.classroom_id
             WHERE {$placeCond}"
        );
        $ri = $roomItems[0] ?? null;
        $itemsTotal = $ri ? (int)$ri->total : 0;
        $itemsWorking = $ri ? (int)$ri->working : 0;
        $readiness = $itemsTotal > 0 ? (int)round($itemsWorking * 100 / $itemsTotal) : 0;
        $readyRooms = $this->scalar(
            "SELECT COUNT(*) AS cnt FROM (
                SELECT c.id,
                       SUM(CASE WHEN i.item_type NOT IN ('cleanliness','air_conditioning','lighting') THEN 1 ELSE 0 END) AS total,
                       SUM(CASE WHEN i.status = 'working' AND i.item_type NOT IN ('cleanliness','air_conditioning','lighting') THEN 1 ELSE 0 END) AS working
                FROM classrooms c LEFT JOIN classroom_items i ON i.classroom_id = c.id
                WHERE {$classroomCond}
                GROUP BY c.id
             ) r WHERE r.total > 0 AND r.working * 100 >= r.total * 90"
        );

        // البلاغات حسب القسم: أكواد معروفة بتسمياتها، والباقي «غيره»
        $deptLabels = [];
        if (function_exists('ticketDepartments')) {
            foreach (ticketDepartments() as $dept) {
                $deptLabel = $lang === 'en' ? (string)$dept['en'] : (string)$dept['ar'];
                $deptLabels[mb_strtolower((string)$dept['code'])] = function_exists('renamedTicketDepartmentLabel')
                    ? renamedTicketDepartmentLabel((string)$dept['code'], $deptLabel, $lang) : $deptLabel;
            }
        }
        if (!isset($deptLabels['warehouses_offices'])) {
            $deptLabels['warehouses_offices'] = $lang === 'en'
                ? 'Warehouses & Offices' : 'فريق المستودعات والمكاتب';
        }
        $deptRows = $this->rows(
            "SELECT COALESCE(team, '') AS team,
                    SUM(CASE WHEN {$openSql} THEN 1 ELSE 0 END) AS open_cnt,
                    SUM(CASE WHEN {$overdueSql} THEN 1 ELSE 0 END) AS overdue_cnt
             FROM tickets GROUP BY COALESCE(team, '')"
        );
        $departments = [];
        $otherOpen = 0;
        $otherOverdue = 0;
        foreach ($deptRows as $row) {
            $rawTeam = trim((string)($row->team ?? ''));
            $code = $rawTeam === '' ? ''
                : (function_exists('mapTicketDepartmentCode')
                    ? mapTicketDepartmentCode($rawTeam)
                    : mb_strtolower($rawTeam));
            if ((int)$row->open_cnt === 0 && (int)$row->overdue_cnt === 0) {
                continue; // قسم 0/0 ما يفيد الإدارة، نخفيه
            }
            if (!isset($deptLabels[$code]) && function_exists('ticketDepartmentLabel')) {
                $legacyLabel = ticketDepartmentLabel($code);
                if ($legacyLabel !== $code && $legacyLabel !== '—') {
                    $deptLabels[$code] = $legacyLabel;
                }
            }
            if (isset($deptLabels[$code])) {
                if (!isset($departments[$code])) {
                    $departments[$code] = ['label' => $deptLabels[$code], 'open' => 0, 'overdue' => 0];
                }
                $departments[$code]['open'] += (int)$row->open_cnt;
                $departments[$code]['overdue'] += (int)$row->overdue_cnt;
            } else {
                $otherOpen += (int)$row->open_cnt;
                $otherOverdue += (int)$row->overdue_cnt;
            }
        }
        usort($departments, fn($a, $b) => $b['open'] <=> $a['open']);
        if ($otherOpen > 0 || $otherOverdue > 0) {
            $strings = function_exists('langStrings') ? langStrings($lang) : [];
            $departments[] = [
                'label' => (string)($strings['mgmt_dept_other'] ?? 'Other'),
                'open' => $otherOpen,
                'overdue' => $otherOverdue,
            ];
        }

        // أكثر الأماكن بلاغات آخر 90 يوم: اسم المكان والمقر بس
        $topPlaces = $this->rows(
            "SELECT tp.place_type,
                    CASE WHEN tp.place_type = 'lab' THEN l.name ELSE c.name END AS place_name,
                    CASE WHEN tp.place_type = 'lab' THEN l.campus ELSE c.campus END AS campus,
                    CASE WHEN tp.place_type = 'lab' THEN '' ELSE c.building END AS building,
                    COUNT(DISTINCT tp.ticket_id) AS cnt
             FROM ticket_places tp
             INNER JOIN tickets t ON t.id = tp.ticket_id
             LEFT JOIN labs l ON tp.place_type = 'lab' AND l.id = tp.place_id
             LEFT JOIN classrooms c ON tp.place_type IN ('classroom', 'warehouse', 'office') AND c.id = tp.place_id
             WHERE t.created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)
               AND (l.id IS NOT NULL OR c.id IS NOT NULL)
             GROUP BY tp.place_type, tp.place_id, place_name, campus, building
             ORDER BY cnt DESC, place_name ASC LIMIT 5"
        );
        if ($topPlaces === []) {
            // نسخ قديمة بدون جدول الربط: أول معمل/قاعة من أعمدة البلاغ
            $topPlaces = $this->rows(
                "SELECT 'lab' AS place_type, l.name AS place_name, l.campus AS campus, '' AS building, COUNT(*) AS cnt
                 FROM tickets t INNER JOIN labs l ON l.id = t.lab_id
                 WHERE t.created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)
                 GROUP BY l.id, l.name, l.campus
                 UNION ALL
                 SELECT 'classroom', c.name, c.campus, c.building, COUNT(*)
                 FROM tickets t INNER JOIN classrooms c ON c.id = t.classroom_id
                 WHERE t.created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)
                 GROUP BY c.id, c.name, c.campus, c.building
                 ORDER BY cnt DESC, place_name ASC LIMIT 5"
            );
        }

        // «اليوم» بتوقيت الرياض، مو توقيت خادم قاعدة البيانات
        // (الاستضافة ممكن تكون UTC فتتأخر الحجوزات 3 ساعات)
        $todayRiyadh = (new DateTimeImmutable('now', new DateTimeZone('Asia/Riyadh')))->format('Y-m-d');

        return [
            'labs' => $this->scalar("SELECT COUNT(*) AS cnt FROM labs"),
            'classrooms' => $this->scalar("SELECT COUNT(*) AS cnt FROM classrooms c WHERE {$classroomCond}"),
            'warehouses' => $hasPlaceType ? $this->scalar("SELECT COUNT(*) AS cnt FROM classrooms WHERE place_type = 'warehouse'") : 0,
            'offices' => $hasPlaceType ? $this->scalar("SELECT COUNT(*) AS cnt FROM classrooms WHERE place_type = 'office'") : 0,
            'places_attention' => isset($placeItems[0]) ? (int)$placeItems[0]->attention : 0,
            'lab_devices' => $this->scalar("SELECT COALESCE(SUM(device_count), 0) AS cnt FROM lab_device_groups"),
            'assets' => $this->scalar("SELECT COUNT(*) AS cnt FROM assets"),
            'readiness' => $readiness,
            'ready_rooms' => $readyRooms,
            'items_maintenance' => $ri ? (int)$ri->maintenance : 0,
            'items_missing' => $ri ? (int)$ri->missing : 0,
            'items_damaged' => $ri ? (int)$ri->damaged : 0,
            'tickets_open' => $this->scalar("SELECT COUNT(*) AS cnt FROM tickets WHERE {$openSql}"),
            'tickets_overdue' => $this->scalar("SELECT COUNT(*) AS cnt FROM tickets WHERE {$overdueSql}"),
            'tickets_unassigned' => $this->scalar("SELECT COUNT(*) AS cnt FROM tickets WHERE {$openSql} AND COALESCE(assigned_to, 0) <= 0"),
            'departments' => $departments,
            'top_places' => array_map(fn($r) => [
                'type' => (string)($r->place_type ?? ''),
                'name' => (string)($r->place_name ?? ''),
                'campus' => (string)($r->campus ?? ''),
                'building' => (string)($r->building ?? ''),
                'count' => (int)($r->cnt ?? 0),
            ], $topPlaces),
            'bookings_today' => $this->scalar("SELECT COUNT(*) AS cnt FROM bookings WHERE booking_date = :today AND status = 'confirmed' AND place_type IN ('lab', 'classroom')", [':today' => $todayRiyadh]),
            'bookings_labs_today' => $this->scalar("SELECT COUNT(*) AS cnt FROM bookings WHERE booking_date = :today AND status = 'confirmed' AND place_type = 'lab'", [':today' => $todayRiyadh]),
            'bookings_rooms_today' => $this->scalar("SELECT COUNT(*) AS cnt FROM bookings WHERE booking_date = :today AND status = 'confirmed' AND place_type = 'classroom'", [':today' => $todayRiyadh]),
            'spare_low' => $this->scalar("SELECT COUNT(*) AS cnt FROM spare_parts WHERE {$spareLowSql}"),
            'spare_out' => $this->scalar("SELECT COUNT(*) AS cnt FROM spare_parts WHERE {$spareOutSql}"),
        ];
    }
}
