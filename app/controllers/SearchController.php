<?php

if (!function_exists('can') && defined('APPROOT') && is_file(APPROOT . '/helpers/rbac_helper.php')) {
    require_once APPROOT . '/helpers/rbac_helper.php';
}
if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
    require_once APPROOT . '/models/DeviceSpec.php';
}
if (!function_exists('featureLicensesEnabled') && defined('APPROOT') && is_file(APPROOT . '/helpers/feature_flags_helper.php')) {
    require_once APPROOT . '/helpers/feature_flags_helper.php';
}
if (!class_exists('Lab') && defined('APPROOT') && is_file(APPROOT . '/models/Lab.php')) {
    require_once APPROOT . '/models/Lab.php';
}
if (!class_exists('Classroom') && defined('APPROOT') && is_file(APPROOT . '/models/Classroom.php')) {
    require_once APPROOT . '/models/Classroom.php';
}

class SearchController extends Controller
{
    private $db;

    public function __construct()
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        $this->db = new Database();
    }

    public function global()
    {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');

        $q = trim((string)($_GET['q'] ?? ''));
        if (mb_strlen($q) < 1) {
            echo json_encode(['ok' => true, 'groups' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $canCheck = fn(string $perm): bool => function_exists('can')
            ? can($perm)
            : (function_exists('isSuperAdmin') && isSuperAdmin());

        $groups = [];

        // 1) الأصول والأجهزة
        if ($canCheck('assets.view')) {
            $assets = $this->searchAssets($q);
            if (!empty($assets)) {
                $groups[] = ['title' => 'الأصول والأجهزة', 'icon' => 'bi-pc-display', 'items' => $assets];
            }
        }

        // 2) أنواع الأجهزة: ملخص توزيعها ورابط لخريطة «أين يوجد؟»
        if ($canCheck('device_types.view')) {
            $types = $this->searchDeviceTypes($q);
            if (!empty($types)) {
                $groups[] = ['title' => 'أنواع الأجهزة ومواصفاتها', 'icon' => 'bi-diagram-3', 'items' => $types];
            }
        }

        // 2ب) بنود رصد العهد برقم الصنف: توصل للبند وأماكنه مباشرة
        if ($canCheck('reports.view')) {
            $rasd = $this->searchRasdItems($q);
            if (!empty($rasd)) {
                $groups[] = [
                    'title' => function_exists('t') ? t('rasd_title') : 'رصد العهد العينية',
                    'icon' => 'bi-clipboard-data',
                    'items' => $rasd,
                ];
            }
        }

        // 3) المعامل (labs.view بس، وبنفس نطاق مواقع صفحة المعامل:
        // مسؤول القاعات ما يشوفها، والمحاضر يشوفها مثل صفحتها)
        if ($canCheck('labs.view')) {
            $labs = $this->searchLabs($q);
            if (!empty($labs)) {
                $groups[] = [
                    'title' => function_exists('t') ? t('labs_title') : 'المعامل',
                    'icon' => 'bi-pc-display-horizontal',
                    'items' => $labs,
                ];
            }
        }

        // 4) القاعات الدراسية (classrooms.view بس، وبنفس نطاق صفحة القاعات)
        if ($canCheck('classrooms.view')) {
            $classrooms = $this->searchClassrooms($q);
            if (!empty($classrooms)) {
                $groups[] = [
                    'title' => function_exists('t') ? t('classrooms_title') : 'القاعات الدراسية',
                    'icon' => 'bi-door-open',
                    'items' => $classrooms,
                ];
            }
        }

        // 4ب) المستودعات والمكاتب (warehouses_offices.view بس، نفس النطاق)
        if ($canCheck('warehouses_offices.view')) {
            $places = $this->searchPlaces($q);
            if (!empty($places)) {
                $groups[] = [
                    'title' => function_exists('t') ? t('places_title') : 'المستودعات والمكاتب',
                    'icon' => 'bi-box-seam',
                    'items' => $places,
                ];
            }
        }

        // 5) قطع الغيار
        if ($canCheck('spare_parts.view')) {
            $parts = $this->searchSpareParts($q);
            if (!empty($parts)) {
                $groups[] = ['title' => 'قطع الغيار', 'icon' => 'bi-tools', 'items' => $parts];
            }
        }

        // 6) البلاغات
        if ($canCheck('tickets.view')) {
            $tickets = $this->searchTickets($q);
            if (!empty($tickets)) {
                $groups[] = ['title' => 'البلاغات', 'icon' => 'bi-ticket-perforated', 'items' => $tickets];
            }
        }

        // 7) التراخيص
        if (function_exists('featureLicensesEnabled') && featureLicensesEnabled() && $canCheck('licenses.view')) {
            $licenses = $this->searchLicenses($q);
            if (!empty($licenses)) {
                $groups[] = ['title' => 'التراخيص والبرامج', 'icon' => 'bi-patch-check', 'items' => $licenses];
            }
        }

        // 8) المواقع
        if ($canCheck('locations.view')) {
            $locations = $this->searchLocations($q);
            if (!empty($locations)) {
                $groups[] = ['title' => 'المواقع والمعامل', 'icon' => 'bi-geo-alt', 'items' => $locations];
            }
        }

        // 9) الموظفون
        if ($canCheck('users.view')) {
            $users = $this->searchUsers($q);
            if (!empty($users)) {
                $groups[] = ['title' => 'الموظفون', 'icon' => 'bi-people', 'items' => $users];
            }
        }

        echo json_encode(['ok' => true, 'groups' => $groups], JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function searchAssets(string $q): array
    {
        $items = [];
        try {
            $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
            $uid         = (int)($_SESSION['user_id'] ?? 0);
            $scopeSql    = '';
            $bindUid     = false;
            $scopeBinds  = [];

            if (is_array($allowedLocs)) {
                $cleanLocs = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));
                if (empty($cleanLocs)) {
                    // نطاق own: عهدة الموظف فقط
                    if ($uid <= 0) {
                        return [];
                    }
                    $scopeSql = " AND assigned_to = :rb_uid ";
                    $bindUid  = true;
                } else {
                    // نطاق locations: المواقع المحددة وفروعها + عهدة الموظف الشخصية
                    $placeholders = [];
                    foreach ($cleanLocs as $i => $lid) {
                        $placeholders[] = ':rb_loc' . $i;
                        $scopeBinds[':rb_loc' . $i] = $lid;
                    }
                    $inList = implode(',', $placeholders);
                    if ($uid > 0) {
                        $scopeSql = " AND (location_id IN ({$inList}) OR assigned_to = :rb_uid) ";
                        $bindUid  = true;
                    } else {
                        $scopeSql = " AND location_id IN ({$inList}) ";
                    }
                }
            }

            $kw = Database::likeContains($q);
            $this->db->query("SELECT id, asset_tag, brand, model, type, serial_no, status
                              FROM assets
                              WHERE (asset_tag LIKE :q1
                                 OR serial_no LIKE :q2
                                 OR brand LIKE :q3
                                 OR model LIKE :q4
                                 OR type LIKE :q5
                                 OR mac_address LIKE :q6)
                                {$scopeSql}
                              ORDER BY id DESC
                              LIMIT 6");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':q2', $kw);
            $this->db->bind(':q3', $kw);
            $this->db->bind(':q4', $kw);
            $this->db->bind(':q5', $kw);
            $this->db->bind(':q6', $kw);
            if ($bindUid) {
                $this->db->bind(':rb_uid', $uid);
            }
            foreach ($scopeBinds as $k => $v) {
                $this->db->bind($k, $v);
            }

            foreach ($this->db->resultSet() ?: [] as $a) {
                $name = trim(($a->brand ?? '') . ' ' . ($a->model ?? '')) ?: ($a->type ?? 'جهاز');
                $tag  = !empty($a->asset_tag) ? " [{$a->asset_tag}]" : '';
                $sn   = !empty($a->serial_no) ? "SN: {$a->serial_no}" : ($a->type ?? '');

                $items[] = [
                    'title'    => $name . $tag,
                    'subtitle' => $sn,
                    'badge'    => (string)($a->status ?? ''),
                    'url'      => url('assets/show', ['id' => '']) . (int)$a->id,
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }


    /** عدد روابط التوافق المؤكدة لمعرفات (spec_id أو part_id)، صفر لو الجدول ناقص */
    private function compatCounts(string $column, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($v) => $v > 0)));
        if ($ids === [] || !in_array($column, ['spec_id', 'part_id'], true)) {
            return [];
        }
        try {
            $ph = [];
            foreach ($ids as $i => $id) {
                $ph[] = ':compat_' . $i;
            }
            $this->db->query("SELECT {$column} AS ref_id, COUNT(*) AS c
                              FROM spare_part_compat
                              WHERE {$column} IN (" . implode(',', $ph) . ")
                              GROUP BY {$column}");
            foreach ($ids as $i => $id) {
                $this->db->bind(':compat_' . $i, $id);
            }
            $out = [];
            foreach (($this->db->resultSet() ?: []) as $r) {
                $out[(int)$r->ref_id] = (int)$r->c;
            }
            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }

    private function searchDeviceTypes(string $q): array
    {
        $items = [];
        try {
            // عدّادات التوزيع عبر spec_id مثل كتالوج الأنواع تماماً،
            // مع حماية غياب جداول/أعمدة القاعات في النسخ القديمة
            $hasClassroomSpec = false;
            try {
                $this->db->query("SHOW COLUMNS FROM `classroom_items` LIKE 'spec_id'");
                $hasClassroomSpec = (bool)$this->db->single();
            } catch (Throwable $e) {
                $hasClassroomSpec = false;
            }
            $hasUnlinked = false;
            if ($hasClassroomSpec) {
                try {
                    $this->db->query("SHOW COLUMNS FROM `classroom_items` LIKE 'spec_unlinked'");
                    $hasUnlinked = (bool)$this->db->single();
                } catch (Throwable $e) {
                    $hasUnlinked = false;
                }
            }
            $unlinkedCond = $hasUnlinked
                ? " AND (ci.spec_unlinked IS NULL OR ci.spec_unlinked = 0)" : "";
            $hasPlaceType = false;
            try {
                $this->db->query("SHOW COLUMNS FROM `classrooms` LIKE 'place_type'");
                $hasPlaceType = (bool)$this->db->single();
            } catch (Throwable $e) {
                $hasPlaceType = false;
            }
            $mkCount = function (string $typeCond) use ($hasClassroomSpec, $hasPlaceType, $unlinkedCond): string {
                if (!$hasClassroomSpec) return "0";
                $join = $hasPlaceType ? " JOIN classrooms cr ON cr.id = ci.classroom_id" : "";
                return "(SELECT COALESCE(SUM(CASE WHEN ci.quantity > 0 THEN ci.quantity ELSE 0 END),0)
                      FROM classroom_items ci{$join}
                      WHERE ci.spec_id = ds.id{$unlinkedCond} AND {$typeCond})";
            };
            $roomsCount = $mkCount($hasPlaceType
                ? "COALESCE(NULLIF(cr.place_type,''),'classroom') = 'classroom'" : "1=1");
            $placesCount = $hasPlaceType ? $mkCount("cr.place_type IN ('warehouse','office')") : "0";
            $kw = Database::likeContains($q);
            $this->db->query("SELECT ds.id, ds.name, ds.brand,
                    (SELECT COALESCE(SUM(g.device_count),0) FROM lab_device_groups g
                      WHERE g.spec_id = ds.id) AS labs_devices,
                    {$roomsCount} AS classroom_devices,
                    {$placesCount} AS place_devices,
                    (SELECT COUNT(*) FROM assets a WHERE a.spec_id = ds.id) AS assets_count,
                    ((SELECT COALESCE(SUM(g2.device_count),0) FROM lab_device_groups g2
                       WHERE g2.spec_id = ds.id)
                     + {$roomsCount} + {$placesCount}
                     + (SELECT COUNT(*) FROM assets a2 WHERE a2.spec_id = ds.id)) AS total_devices
                  FROM device_specs ds
                  WHERE ds.name LIKE :q1 OR ds.brand LIKE :q2 OR ds.type LIKE :q3
                     OR ds.cpu LIKE :q4 OR ds.gpu LIKE :q5
                  ORDER BY total_devices DESC, ds.name ASC
                  LIMIT 5");
            foreach ([':q1', ':q2', ':q3', ':q4', ':q5'] as $ph) {
                $this->db->bind($ph, $kw);
            }
            $foundSpecs = $this->db->resultSet() ?: [];
            // خصم المكرر بنفس طريقة الخريطة والكتالوج حتى يكون المجموع واحداً
            $deductBySpec = [];
            if ($foundSpecs && class_exists('DeviceSpec')) {
                try {
                    $specIds = array_values(array_unique(array_filter(
                        array_map(fn($sp) => (int)$sp->id, $foundSpecs), fn($v) => $v > 0)));
                    $occurrences = [];
                    $specPlaceholders = function (string $tag) use ($specIds): array {
                        $ph = [];
                        foreach ($specIds as $i => $sid) {
                            $ph[] = ':' . $tag . $i;
                        }
                        return $ph !== [] ? $ph : ['0'];
                    };
                    $this->db->query("SELECT id, spec_id, serial_no FROM assets WHERE spec_id IN ("
                        . implode(',', $specPlaceholders('spec_a')) . ")");
                    foreach ($specIds as $i => $sid) {
                        $this->db->bind(':spec_a' . $i, $sid);
                    }
                    foreach ($this->db->resultSet() ?: [] as $a) {
                        $occurrences[] = ['kind' => 'asset', 'spec_id' => (int)$a->spec_id,
                            'serial' => trim((string)($a->serial_no ?? '')),
                            'asset_id' => (int)$a->id, 'item_id' => 0, 'quantity' => 1];
                    }
                    if ($hasClassroomSpec) {
                        $ptSel = $hasPlaceType ? ", cr.place_type AS place_type" : ", 'classroom' AS place_type";
                        $ptJoin = $hasPlaceType ? " LEFT JOIN classrooms cr ON cr.id = ci.classroom_id" : "";
                        $this->db->query("SELECT ci.id, ci.spec_id, ci.serial, ci.quantity{$ptSel} FROM classroom_items ci{$ptJoin}
                                          WHERE ci.spec_id IN (" . implode(',', $specPlaceholders('spec_c')) . "){$unlinkedCond}");
                        foreach ($specIds as $i => $sid) {
                            $this->db->bind(':spec_c' . $i, $sid);
                        }
                        foreach ($this->db->resultSet() ?: [] as $ci) {
                            $occurrences[] = ['kind' => in_array((string)($ci->place_type ?? ''), ['warehouse', 'office'], true) ? 'place' : 'classroom', 'spec_id' => (int)$ci->spec_id,
                                'serial' => trim((string)($ci->serial ?? '')),
                                'asset_id' => 0, 'item_id' => (int)$ci->id,
                                'quantity' => max(0, (int)$ci->quantity)];
                        }
                    }
                    foreach (DeviceSpec::duplicateExtras($occurrences)['extras'] as $extra) {
                        $deductBySpec[(int)$extra['spec_id']][$extra['kind']] =
                            (int)($deductBySpec[(int)$extra['spec_id']][$extra['kind']] ?? 0) + 1;
                    }
                } catch (Throwable $e) {
                    $deductBySpec = [];
                }
            }
            $canSpare = function_exists('can') ? can('spare_parts.view')
                : (function_exists('isSuperAdmin') && isSuperAdmin());
            $compatPartCounts = $canSpare
                ? $this->compatCounts('spec_id', array_map(fn($sp) => (int)$sp->id, $foundSpecs))
                : [];
            foreach ($foundSpecs as $sp) {
                $labs = max(0, (int)($sp->labs_devices ?? 0));
                $rooms = max(0, (int)($sp->classroom_devices ?? 0)
                    - (int)($deductBySpec[(int)$sp->id]['classroom'] ?? 0));
                $places = max(0, (int)($sp->place_devices ?? 0)
                    - (int)($deductBySpec[(int)$sp->id]['place'] ?? 0));
                $assets = max(0, (int)($sp->assets_count ?? 0)
                    - (int)($deductBySpec[(int)$sp->id]['asset'] ?? 0));
                $deduct = (int)($deductBySpec[(int)$sp->id]['classroom'] ?? 0)
                    + (int)($deductBySpec[(int)$sp->id]['place'] ?? 0)
                    + (int)($deductBySpec[(int)$sp->id]['asset'] ?? 0);
                $total = $labs + $rooms + $places + $assets;
                $subtitle = function_exists('t')
                    ? t($deduct > 0 ? 'dist_search_summary_dup' : 'dist_search_summary', [
                        'total' => $total, 'labs' => $labs,
                        'classrooms' => $rooms, 'places' => $places, 'assets' => $assets,
                        'count' => $deduct,
                      ])
                    : "المجموع {$total}: معامل {$labs} · قاعات {$rooms} · أصول {$assets}";
                if ($compatPartCounts !== [] && (int)($compatPartCounts[(int)$sp->id] ?? 0) > 0
                    && function_exists('t')) {
                    $subtitle .= ' · ' . t('parts_compat_search_parts_count', [
                        'count' => (int)$compatPartCounts[(int)$sp->id],
                    ]);
                }
                $items[] = [
                    'title' => (string)($sp->name ?? ''),
                    'subtitle' => $subtitle,
                    'badge' => $total . ' ' . (function_exists('t') ? t('specs_usage_device_word') : 'جهاز'),
                    'url' => url('assets/spec_distribution', ['id' => '']) . (int)$sp->id,
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }


    /**
     * بنود رصد العهد برقم الصنف أو الاسم (reports.view، نفس بوابة
     * الصفحة). الرابط يفتح صفحة رصد العهد مفلترة برقم الصنف
     * وتفاصيل «أين يوجد؟» مفتوحة. عدّادات الأماكن تظهر فقط
     * لأقسام عند المستخدم صلاحية عرضها، فلا تتسرب أرقام قسم محجوب.
     */
    private function searchRasdItems(string $q): array
    {
        $items = [];
        try {
            // أرقام عربية مشرقية تتحول لأرقام لاتينية للمطابقة
            $normalized = strtr($q, [
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            ]);
            $kw = Database::likeContains($normalized);
            $kwName = Database::likeContains($q);
            $this->db->query("SELECT id, item_number, name FROM rasd_items
                WHERE item_number LIKE :q1 ESCAPE '\\\\'
                   OR name LIKE :q2 ESCAPE '\\\\'
                ORDER BY CASE WHEN item_number = :exact THEN 0
                              WHEN item_number LIKE :prefix ESCAPE '\\\\' THEN 1 ELSE 2 END,
                         item_number ASC
                LIMIT 5");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':q2', $kwName);
            $this->db->bind(':exact', $normalized);
            $this->db->bind(':prefix', Database::likeStartsWith($normalized));
            $found = $this->db->resultSet() ?: [];
            if ($found === []) {
                return [];
            }
            $can = fn(string $perm): bool => function_exists('can')
                ? can($perm)
                : (function_exists('isSuperAdmin') && isSuperAdmin());
            foreach ($found as $row) {
                $counts = ['labs' => 0, 'classrooms' => 0, 'places' => 0, 'assets' => 0];
                try {
                    $this->db->query("SELECT
                        (SELECT COALESCE(SUM(g.device_count),0)
                           FROM rasd_item_specs l
                           JOIN lab_device_groups g ON g.spec_id = l.spec_id
                          WHERE l.item_id = :id1) AS labs,
                        (SELECT COALESCE(SUM(CASE WHEN ci.quantity > 0 THEN ci.quantity ELSE 0 END),0)
                           FROM rasd_item_specs l
                           JOIN classroom_items ci ON ci.spec_id = l.spec_id
                           JOIN classrooms cr ON cr.id = ci.classroom_id
                          WHERE l.item_id = :id2
                            AND COALESCE(NULLIF(cr.place_type,''),'classroom') = 'classroom'
                            AND (ci.spec_unlinked IS NULL OR ci.spec_unlinked = 0)) AS classrooms,
                        (SELECT COALESCE(SUM(CASE WHEN ci.quantity > 0 THEN ci.quantity ELSE 0 END),0)
                           FROM rasd_item_specs l
                           JOIN classroom_items ci ON ci.spec_id = l.spec_id
                           JOIN classrooms cr ON cr.id = ci.classroom_id
                          WHERE l.item_id = :id3
                            AND cr.place_type IN ('warehouse','office')
                            AND (ci.spec_unlinked IS NULL OR ci.spec_unlinked = 0)) AS places,
                        (SELECT COUNT(*) FROM rasd_item_specs l
                           JOIN assets a ON a.spec_id = l.spec_id
                          WHERE l.item_id = :id4
                            AND LOWER(COALESCE(a.status, '')) NOT IN
                                ('retired', 'مكهن', 'disposed', 'مستبعد')) AS assets");
                    foreach ([':id1', ':id2', ':id3', ':id4'] as $ph) {
                        $this->db->bind($ph, (int)$row->id);
                    }
                    $c = $this->db->single();
                    if ($c) {
                        foreach (array_keys($counts) as $k) {
                            $counts[$k] = max(0, (int)($c->$k ?? 0));
                        }
                    }
                } catch (Throwable $e) {
                    // أعمدة ربط ناقصة بقاعدة قديمة: البند يظهر بلا عدّادات
                }
                $parts = [];
                if ($can('labs.view')) {
                    $parts[] = t('rasd_col_labs') . ' ' . $counts['labs'];
                }
                if ($can('classrooms.view')) {
                    $parts[] = t('rasd_col_classrooms') . ' ' . $counts['classrooms'];
                }
                if ($can('warehouses_offices.view')) {
                    $parts[] = t('rasd_col_places') . ' ' . $counts['places'];
                }
                if ($can('assets.view')) {
                    $parts[] = t('rasd_col_custody') . ' ' . $counts['assets'];
                }
                $number = trim((string)($row->item_number ?? ''));
                $items[] = [
                    'title' => ($number !== '' ? $number . ' — ' : '')
                        . (string)($row->name ?? ''),
                    'subtitle' => $parts !== []
                        ? implode(' · ', $parts)
                        : (function_exists('t') ? t('rasd_detail_where') : ''),
                    'badge' => function_exists('t') ? t('rasd_item_number') : '',
                    'url' => url('reports/rasd', [
                        'q' => $number !== '' ? $number : (string)($row->name ?? ''),
                    ]),
                ];
            }
        } catch (Throwable $e) {
            // جدول رصد العهد غير موجود بعد: لا نتائج ولا كسر بحث
            return [];
        }
        return $items;
    }

    /**
     * المعامل بنفس بحث ونطاق صفحة المعامل تماماً: Lab::getAll تبحث
     * بالاسم والمقر ونوع الجهاز والمعالج، والنطاق من
     * allowedLocationIdsForCurrentUser (null = الكل ويشمل وضع «عهدتي
     * فقط» مثل الصفحة، [] = لا شيء، [ids] = مواقع محددة وفروعها
     * وقاعات/معامل مبنى مصرح به).
     */
    private function searchLabs(string $q): array
    {
        $items = [];
        if (!class_exists('Lab')) {
            return $items;
        }
        try {
            $labModel = new Lab();
            $allowed = $labModel->allowedLocationIdsForCurrentUser();
            $rows = array_slice($labModel->getAll($q, '', $allowed), 0, 6);
            foreach ($rows as $lab) {
                $devices = max(0, (int)($lab->devices_total ?? 0));
                $campus = trim((string)($lab->campus ?? ''));
                $items[] = [
                    'title' => (string)($lab->name ?? ''),
                    'subtitle' => $campus,
                    'badge' => $devices . ' ' . (function_exists('t') ? t('specs_usage_device_word') : 'جهاز'),
                    'url' => url('labs/show', ['id' => (int)$lab->id]),
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    /**
     * نطاق مواقع القاعات مثل ClassroomsController::allowedLocs بالضبط:
     * null = الكل (ويشمل وضع «عهدتي فقط» مثل صفحة القاعات) |
     * [] = لا شيء | [ids] = مواقع محددة وفروعها وقاعات مبنى مصرح به.
     * فشل قراءة النطاق = إغلاق لا فتح.
     */
    private function classroomsAllowedLocs(): ?array
    {
        if ((function_exists('isSuperAdmin') && isSuperAdmin()) || !class_exists('RolePermission')) {
            return null;
        }
        try {
            $role = function_exists('normalizedUserRole')
                ? normalizedUserRole()
                : (function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user'));
            $scope = (new RolePermission())->getRoleScope((string)$role);
        } catch (Throwable $e) {
            return [];
        }
        if (($scope['mode'] ?? 'all') !== 'locations') {
            return null;
        }
        $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowed === null) {
            return null;
        }
        if ($allowed === []) {
            return [];
        }
        $extra = [];
        if (class_exists('Classroom')) {
            try {
                $extra = (new Classroom())->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? []);
            } catch (Throwable $e) {
                $extra = [];
            }
        }
        return array_values(array_unique(array_merge(array_map('intval', $allowed), $extra)));
    }

    /**
     * القاعات بنفس بحث ونطاق صفحة القاعات: Classroom::getAll تبحث
     * بالاسم والمقر والمبنى ونوع العنصر وماركته ورقمه التسلسلي،
     * والجاهزية بنفس حساب الصفحة (عناصر التجهيز بس).
     */
    private function searchClassrooms(string $q): array
    {
        $items = [];
        if (!class_exists('Classroom')) {
            return $items;
        }
        try {
            $roomModel = new Classroom();
            $rows = array_slice($roomModel->getAll($q, '', $this->classroomsAllowedLocs()), 0, 6);
            foreach ($rows as $room) {
                $parts = array_values(array_filter([
                    trim((string)($room->campus ?? '')),
                    trim((string)($room->building ?? '')),
                ], fn($v) => $v !== ''));
                $capacity = (int)($room->capacity ?? 0);
                if ($capacity > 0 && function_exists('t')) {
                    $parts[] = t('classrooms_capacity_value', ['count' => $capacity]);
                }
                $readinessTotal = Classroom::roomReadinessTotal($room);
                $badge = $readinessTotal > 0
                    ? (function_exists('t') ? t('classrooms_readiness') : 'الجاهزية')
                        . ' ' . Classroom::roomReadiness($room) . '%'
                    : (function_exists('t') ? t('classrooms_readiness_empty') : 'غير مجهزة');
                $items[] = [
                    'title' => (string)($room->name ?? ''),
                    'subtitle' => implode(' · ', $parts),
                    'badge' => $badge,
                    'url' => url('classrooms/show', ['id' => (int)$room->id]),
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    /** مستودعات ومكاتب بنفس بحث ونطاق صفحة الأماكن، بدون جاهزية قاعة */
    private function searchPlaces(string $q): array
    {
        $items = [];
        if (!class_exists('Classroom')) {
            return $items;
        }
        try {
            $roomModel = new Classroom();
            $rows = array_slice($roomModel->getAll(
                $q, '', $this->classroomsAllowedLocs(), Classroom::WAREHOUSE_OFFICE_TYPES
            ), 0, 6);
            foreach ($rows as $room) {
                $parts = array_values(array_filter([
                    trim((string)($room->campus ?? '')),
                    trim((string)($room->building ?? '')),
                ], fn($v) => $v !== ''));
                $items[] = [
                    'title' => (string)($room->name ?? ''),
                    'subtitle' => implode(' · ', $parts),
                    'badge' => Classroom::placeTypeLabel((string)($room->place_type ?? 'warehouse')),
                    'url' => url('places/show', ['id' => (int)$room->id]),
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    private function searchSpareParts(string $q): array
    {
        $items = [];
        try {
            $kw = Database::likeContains($q);
            // نفس نطاق صفحة القطع الموحد، شاملاً مستودع/مكتب مبنى مصرح
            if (!class_exists('SparePart') && defined('APPROOT')
                && is_file(APPROOT . '/models/SparePart.php')) {
                require_once APPROOT . '/models/SparePart.php';
            }
            $scopeBinds = [];
            $scopeSql = class_exists('SparePart')
                ? SparePart::locationScopeSql($scopeBinds, 'rb_loc') : '';
            // عمودا التصنيف والمواصفات قد لا يكونان موجودين قبل أول
            // فتح لصفحة قطع الغيار (الترحيل هناك)، فنتحقق قبل استخدامهما.
            $this->db->query("SHOW COLUMNS FROM `spare_parts`");
            $spareCols = array_map(
                fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''),
                $this->db->resultSet() ?: []
            );
            $hasSpecs = in_array('specs', $spareCols, true);
            $hasCategory = in_array('category', $spareCols, true);
            $extraCols = ($hasCategory ? ', category' : '') . ($hasSpecs ? ', specs' : '');
            $extraLike = ($hasSpecs ? ' OR specs LIKE :q3' : '')
                . ($hasCategory ? ' OR category LIKE :q4' : '');
            $this->db->query("SELECT id, name, part_number, quantity, min_quantity{$extraCols}
                              FROM spare_parts
                              WHERE (name LIKE :q1 OR part_number LIKE :q2{$extraLike}){$scopeSql}
                              ORDER BY name ASC
                              LIMIT 6");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':q2', $kw);
            if ($hasSpecs) {
                $this->db->bind(':q3', $kw);
            }
            if ($hasCategory) {
                $this->db->bind(':q4', $kw);
            }
            foreach ($scopeBinds as $k => $v) {
                $this->db->bind($k, $v);
            }

            $foundParts = $this->db->resultSet() ?: [];
            $canTypes = function_exists('can') ? can('device_types.view')
                : (function_exists('isSuperAdmin') && isSuperAdmin());
            $compatTypeCounts = $canTypes
                ? $this->compatCounts('part_id', array_map(fn($p) => (int)$p->id, $foundParts))
                : [];
            foreach ($foundParts as $p) {
                $qty = (int)($p->quantity ?? 0);
                $pn  = !empty($p->part_number) ? "PN: {$p->part_number} — " : '';
                $specSummary = '';
                if (!empty($p->specs) && class_exists('SparePart')) {
                    $specCategory = SparePart::normalizeCategory($p->category ?? '');
                    $specSummary = SparePart::specSummary(
                        $specCategory !== '' ? $specCategory : 'other', $p->specs
                    );
                }

                $compatCount = (int)($compatTypeCounts[(int)$p->id] ?? 0);
                $items[] = [
                    'title'    => (string)($p->name ?? 'قطعة'),
                    'subtitle' => $pn . ($specSummary !== '' ? $specSummary . ' — ' : '')
                        . "المتوفر: {$qty}"
                        . ($compatCount > 0 && function_exists('t')
                            ? ' · ' . t('parts_compat_search_count', ['count' => $compatCount]) : ''),
                    'badge'    => $qty <= 0 ? 'خلصت' : 'متوفر',
                    'url'      => url('spareparts/show', ['id' => (int)$p->id, 'tab' => 'links']),
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    private function searchTickets(string $q): array
    {
        $items = [];
        try {
            $this->db->query("SHOW COLUMNS FROM `tickets`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''), $this->db->resultSet() ?: []);

            $titleCol   = in_array('subject', $cols, true) ? 'subject' : (in_array('title', $cols, true) ? 'title' : 'id');
            $hasLocCol  = in_array('location_id', $cols, true);
            $hasAssetId = in_array('asset_id', $cols, true);

            $ownerCols = array_values(array_intersect(['created_by', 'user_id', 'assigned_to'], $cols));

            $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
            $uid         = (int)($_SESSION['user_id'] ?? 0);
            $scopeSql    = '';
            $scopeBinds  = [];

            if (is_array($allowedLocs)) {
                $cleanLocs = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));

                $ownerParts = [];
                if ($uid > 0) {
                    foreach ($ownerCols as $idx => $oCol) {
                        $pKey              = ':rb_tu' . $idx;
                        $ownerParts[]      = "t.`{$oCol}` = {$pKey}";
                        $scopeBinds[$pKey] = $uid;
                    }
                }
                $ownerExpr = !empty($ownerParts) ? '(' . implode(' OR ', $ownerParts) . ')' : '1=0';

                if (empty($cleanLocs)) {
                    // نطاق own: التذاكر الخاصة بالموظف أو المسندة إليه فقط
                    $scopeSql = " AND {$ownerExpr} ";
                } else {
                    // نطاق locations: تذاكر المواقع المحددة وفروعها أو التذاكر الخاصة به
                    $locParts = [];
                    $inList = function (string $tag) use (&$scopeBinds, $cleanLocs): string {
                        $placeholders = [];
                        foreach ($cleanLocs as $i => $lid) {
                            $key = ':' . $tag . $i;
                            $placeholders[] = $key;
                            $scopeBinds[$key] = $lid;
                        }
                        return implode(',', $placeholders);
                    };
                    if ($hasLocCol) {
                        $locParts[] = "t.location_id IN (" . $inList('rb_tloc') . ")";
                    }
                    if ($hasAssetId) {
                        $locParts[] = "a.location_id IN (" . $inList('rb_aloc') . ")";
                    }
                    $locExpr  = !empty($locParts) ? '(' . implode(' OR ', $locParts) . ')' : '1=0';
                    $scopeSql = " AND ({$locExpr} OR {$ownerExpr}) ";
                }
            }

            // عزل مسؤول القاعات/المعامل في البحث أيضاً
            $hasTicketPlaces = false;
            try {
                $this->db->query("SHOW TABLES LIKE 'ticket_places'");
                $hasTicketPlaces = (bool)$this->db->single();
            } catch (Throwable $e) {
                $hasTicketPlaces = false;
            }
            if (function_exists('departmentTicketScopeSql')) {
                $scopeSql .= departmentTicketScopeSql('t', $scopeBinds, 'dept_search', [
                    'ticket_places' => $hasTicketPlaces,
                    'lab_id' => in_array('lab_id', $cols, true),
                    'classroom_id' => in_array('classroom_id', $cols, true),
                    'team' => in_array('team', $cols, true),
                    'source' => in_array('source', $cols, true),
                    'reporter' => in_array('reporter_email', $cols, true)
                        && in_array('reporter_phone', $cols, true),
                    'beneficiary_id' => in_array('beneficiary_id', $cols, true),
                    'owner_columns' => array_values(array_intersect(
                        ['created_by', 'user_id', 'requested_for_user_id', 'assigned_to'], $cols
                    )),
                ]);
            }

            $cleanId = (int)ltrim($q, '#');
            $kw      = Database::likeContains($q);
            // «فريق المعامل» يلقى العناوين القديمة «الدعم الميداني» والعكس
            $variantSql = '';
            $variantBinds = [];
            if (function_exists('ticketSubjectSearchVariants')) {
                foreach (ticketSubjectSearchVariants($q) as $vi => $variant) {
                    $variantSql .= " OR t.`{$titleCol}` LIKE :q_variant{$vi}";
                    $variantBinds[':q_variant' . $vi] = Database::likeContains($variant);
                }
            }
            $joinSql = $hasAssetId ? "LEFT JOIN assets a ON a.id = t.asset_id" : "";

            $this->db->query("SELECT t.id, t.`{$titleCol}` AS subj, t.status
                              FROM tickets t
                              {$joinSql}
                              WHERE (t.`{$titleCol}` LIKE :q1{$variantSql} OR t.id = :tid)
                                {$scopeSql}
                              ORDER BY t.id DESC
                              LIMIT 6");
            $this->db->bind(':q1', $kw);
            foreach ($variantBinds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $this->db->bind(':tid', $cleanId);
            foreach ($scopeBinds as $k => $v) {
                $this->db->bind($k, $v);
            }

            foreach ($this->db->resultSet() ?: [] as $t) {
                $items[] = [
                    'title'    => 'بلاغ #' . (int)$t->id . ': ' . renamedTicketSubject((string)($t->subj ?? '')),
                    'subtitle' => 'الحالة: ' . ($t->status ?? '-'),
                    'badge'    => '#' . (int)$t->id,
                    'url'      => url('tickets/show', ['id' => '']) . (int)$t->id,
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    private function searchLicenses(string $q): array
    {
        $items = [];
        try {
            $kw = Database::likeContains($q);
            $this->db->query("SELECT id, name, vendor, total_seats, expiry_date
                              FROM licenses
                              WHERE name LIKE :q1 OR vendor LIKE :q2 OR license_key LIKE :q3
                              ORDER BY id DESC
                              LIMIT 5");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':q2', $kw);
            $this->db->bind(':q3', $kw);

            foreach ($this->db->resultSet() ?: [] as $lic) {
                $vendor = !empty($lic->vendor) ? (string)$lic->vendor . ' — ' : '';
                $seats  = (int)($lic->total_seats ?? 0);

                $items[] = [
                    'title'    => (string)($lic->name ?? 'ترخيص'),
                    'subtitle' => $vendor . "المقاعد: {$seats}",
                    'badge'    => !empty($lic->expiry_date) ? (string)$lic->expiry_date : 'ترخيص',
                    'url'      => url('licenses/show', ['id' => '']) . (int)$lic->id,
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    private function searchLocations(string $q): array
    {
        $items = [];
        try {
            $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
            $scopeSql    = '';
            $scopeBinds  = [];

            if (is_array($allowedLocs)) {
                $cleanLocs = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));
                if (empty($cleanLocs)) {
                    return [];
                }
                $placeholders = [];
                foreach ($cleanLocs as $i => $lid) {
                    $placeholders[] = ':rb_loc' . $i;
                    $scopeBinds[':rb_loc' . $i] = $lid;
                }
                $scopeSql = " AND id IN (" . implode(',', $placeholders) . ") ";
            }

            $this->db->query("SHOW COLUMNS FROM `locations`");
            $cols    = array_map(fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''), $this->db->resultSet() ?: []);
            $nameCol = in_array('name_ar', $cols, true) ? 'name_ar' : 'name';
            $hasEn   = in_array('name_en', $cols, true);

            $kw  = Database::likeContains($q);
            $sql = $hasEn
                ? "SELECT id, `{$nameCol}` AS loc_name, name_en FROM locations WHERE (`{$nameCol}` LIKE :q1 OR name_en LIKE :q2) {$scopeSql} LIMIT 5"
                : "SELECT id, `{$nameCol}` AS loc_name FROM locations WHERE `{$nameCol}` LIKE :q1 {$scopeSql} LIMIT 5";

            $this->db->query($sql);
            $this->db->bind(':q1', $kw);
            if ($hasEn) {
                $this->db->bind(':q2', $kw);
            }
            foreach ($scopeBinds as $k => $v) {
                $this->db->bind($k, $v);
            }

            $canEditLoc = function_exists('can') ? can('locations.edit') : (function_exists('isSuperAdmin') && isSuperAdmin());

            foreach ($this->db->resultSet() ?: [] as $l) {
                $items[] = [
                    'title'    => (string)($l->loc_name ?? ('موقع #' . $l->id)),
                    'subtitle' => (string)($l->name_en ?? 'موقع / معمل'),
                    'badge'    => 'موقع',
                    'url'      => $canEditLoc
                        ? url('locations/edit', ['id' => '']) . (int)$l->id
                        : url('locations/index'),
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    private function searchUsers(string $q): array
    {
        $items = [];
        try {

            // نفس رؤية قائمة المستخدمين: المشرف العام الكل، والمدير فريقه
            // المباشر بس، وغيرهم (حتى لو عنده users.view) ما تظهر له حسابات.
            // طلبات التسجيل المعلقة ما تظهر بالبحث.
            $isSuper = function_exists('isSuperAdmin') && isSuperAdmin();
            $role = function_exists('normalizedUserRole')
                ? normalizedUserRole()
                : mb_strtolower(trim((string)($_SESSION['user_role'] ?? '')));
            if (!$isSuper && $role !== 'manager') {
                return [];
            }
            $kw = Database::likeContains($q);
            $scopeSql = $isSuper ? '' : ' AND manager_id = :rb_manager';
            $this->db->query("SELECT id, name, email, role
                              FROM users
                              WHERE (name LIKE :q1 OR email LIKE :q2)
                                AND COALESCE(is_active, 1) <> 2{$scopeSql}
                              ORDER BY name ASC
                              LIMIT 5");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':q2', $kw);
            if (!$isSuper) {
                $this->db->bind(':rb_manager', (int)($_SESSION['user_id'] ?? 0));
            }

            $canEditUser = function_exists('can') ? can('users.edit') : (function_exists('isSuperAdmin') && isSuperAdmin());

            foreach ($this->db->resultSet() ?: [] as $u) {
                $rawRole = (string)($u->role ?? 'user');
                $items[] = [
                    'title'    => (string)($u->name ?? 'موظف'),
                    'subtitle' => (string)($u->email ?? ''),
                    'badge'    => roleDisplayName($rawRole),
                    'url'      => $canEditUser
                        ? url('users/edit', ['id' => '']) . (int)$u->id
                        : url('users/index'),
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }
}