<?php

if (!function_exists('can') && defined('APPROOT') && is_file(APPROOT . '/helpers/rbac_helper.php')) {
    require_once APPROOT . '/helpers/rbac_helper.php';
}
if (!function_exists('featureLicensesEnabled') && defined('APPROOT') && is_file(APPROOT . '/helpers/feature_flags_helper.php')) {
    require_once APPROOT . '/helpers/feature_flags_helper.php';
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

        // 2) قطع الغيار
        if ($canCheck('spare_parts.view')) {
            $parts = $this->searchSpareParts($q);
            if (!empty($parts)) {
                $groups[] = ['title' => 'قطع الغيار', 'icon' => 'bi-tools', 'items' => $parts];
            }
        }

        // 3) التذاكر
        if ($canCheck('tickets.view')) {
            $tickets = $this->searchTickets($q);
            if (!empty($tickets)) {
                $groups[] = ['title' => 'تذاكر الدعم الفني', 'icon' => 'bi-ticket-perforated', 'items' => $tickets];
            }
        }

        // 4) التراخيص
        if (function_exists('featureLicensesEnabled') && featureLicensesEnabled() && $canCheck('licenses.view')) {
            $licenses = $this->searchLicenses($q);
            if (!empty($licenses)) {
                $groups[] = ['title' => 'التراخيص والبرمجيات', 'icon' => 'bi-patch-check', 'items' => $licenses];
            }
        }

        // 5) المواقع
        if ($canCheck('locations.view')) {
            $locations = $this->searchLocations($q);
            if (!empty($locations)) {
                $groups[] = ['title' => 'المواقع والمعامل', 'icon' => 'bi-geo-alt', 'items' => $locations];
            }
        }

        // 6) الموظفون
        if ($canCheck('users.view')) {
            $users = $this->searchUsers($q);
            if (!empty($users)) {
                $groups[] = ['title' => 'الموظفين', 'icon' => 'bi-people', 'items' => $users];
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
                    $idsCsv = implode(',', $cleanLocs);
                    if ($uid > 0) {
                        $scopeSql = " AND (location_id IN ({$idsCsv}) OR assigned_to = :rb_uid) ";
                        $bindUid  = true;
                    } else {
                        $scopeSql = " AND location_id IN ({$idsCsv}) ";
                    }
                }
            }

            $kw = '%' . $q . '%';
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

            foreach ($this->db->resultSet() ?: [] as $a) {
                $name = trim(($a->brand ?? '') . ' ' . ($a->model ?? '')) ?: ($a->type ?? 'جهاز');
                $tag  = !empty($a->asset_tag) ? " [{$a->asset_tag}]" : '';
                $sn   = !empty($a->serial_no) ? "SN: {$a->serial_no}" : ($a->type ?? '');

                $items[] = [
                    'title'    => $name . $tag,
                    'subtitle' => $sn,
                    'badge'    => (string)($a->status ?? ''),
                    'url'      => 'index.php?page=assets/show&id=' . (int)$a->id,
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    private function searchSpareParts(string $q): array
    {
        $items = [];
        try {
            $kw = '%' . $q . '%';
            $this->db->query("SELECT id, name, part_number, quantity, min_quantity
                              FROM spare_parts
                              WHERE name LIKE :q1 OR part_number LIKE :q2
                              ORDER BY name ASC
                              LIMIT 6");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':q2', $kw);

            foreach ($this->db->resultSet() ?: [] as $p) {
                $qty = (int)($p->quantity ?? 0);
                $pn  = !empty($p->part_number) ? "PN: {$p->part_number} — " : '';

                $items[] = [
                    'title'    => (string)($p->name ?? 'قطعة'),
                    'subtitle' => $pn . "المتوفر: {$qty}",
                    'badge'    => $qty <= 0 ? 'نافذ' : 'متوفر',
                    'url'      => 'index.php?page=spareparts/index&q=' . urlencode((string)($p->name ?? '')),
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
                    $idsCsv   = implode(',', $cleanLocs);
                    $locParts = [];
                    if ($hasLocCol) {
                        $locParts[] = "t.location_id IN ({$idsCsv})";
                    }
                    if ($hasAssetId) {
                        $locParts[] = "a.location_id IN ({$idsCsv})";
                    }
                    $locExpr  = !empty($locParts) ? '(' . implode(' OR ', $locParts) . ')' : '1=0';
                    $scopeSql = " AND ({$locExpr} OR {$ownerExpr}) ";
                }
            }

            $cleanId = (int)ltrim($q, '#');
            $kw      = '%' . $q . '%';
            $joinSql = $hasAssetId ? "LEFT JOIN assets a ON a.id = t.asset_id" : "";

            $this->db->query("SELECT t.id, t.`{$titleCol}` AS subj, t.status
                              FROM tickets t
                              {$joinSql}
                              WHERE (t.`{$titleCol}` LIKE :q1 OR t.id = :tid)
                                {$scopeSql}
                              ORDER BY t.id DESC
                              LIMIT 6");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':tid', $cleanId);
            foreach ($scopeBinds as $k => $v) {
                $this->db->bind($k, $v);
            }

            foreach ($this->db->resultSet() ?: [] as $t) {
                $items[] = [
                    'title'    => 'تذكرة #' . (int)$t->id . ': ' . ($t->subj ?? ''),
                    'subtitle' => 'الحالة: ' . ($t->status ?? '-'),
                    'badge'    => '#' . (int)$t->id,
                    'url'      => 'index.php?page=tickets/show&id=' . (int)$t->id,
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    private function searchLicenses(string $q): array
    {
        $items = [];
        try {
            $kw = '%' . $q . '%';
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
                    'url'      => 'index.php?page=licenses/show&id=' . (int)$lic->id,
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

            if (is_array($allowedLocs)) {
                $cleanLocs = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));
                if (empty($cleanLocs)) {
                    return [];
                }
                $idsCsv   = implode(',', $cleanLocs);
                $scopeSql = " AND id IN ({$idsCsv}) ";
            }

            $this->db->query("SHOW COLUMNS FROM `locations`");
            $cols    = array_map(fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''), $this->db->resultSet() ?: []);
            $nameCol = in_array('name_ar', $cols, true) ? 'name_ar' : 'name';
            $hasEn   = in_array('name_en', $cols, true);

            $kw  = '%' . $q . '%';
            $sql = $hasEn
                ? "SELECT id, `{$nameCol}` AS loc_name, name_en FROM locations WHERE (`{$nameCol}` LIKE :q1 OR name_en LIKE :q2) {$scopeSql} LIMIT 5"
                : "SELECT id, `{$nameCol}` AS loc_name FROM locations WHERE `{$nameCol}` LIKE :q1 {$scopeSql} LIMIT 5";

            $this->db->query($sql);
            $this->db->bind(':q1', $kw);
            if ($hasEn) {
                $this->db->bind(':q2', $kw);
            }

            $canEditLoc = function_exists('can') ? can('locations.edit') : (function_exists('isSuperAdmin') && isSuperAdmin());

            foreach ($this->db->resultSet() ?: [] as $l) {
                $items[] = [
                    'title'    => (string)($l->loc_name ?? ('موقع #' . $l->id)),
                    'subtitle' => (string)($l->name_en ?? 'موقع / معمل'),
                    'badge'    => 'موقع',
                    'url'      => $canEditLoc
                        ? 'index.php?page=locations/edit&id=' . (int)$l->id
                        : 'index.php?page=locations/index',
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    private function searchUsers(string $q): array
    {
        $items = [];
        try {
            $roleLabels = [
                'super_admin'   => 'مشرف عام',
                'superadmin'    => 'مشرف عام',
                'manager'       => 'مدير تقنية',
                'technician'    => 'فني دعم',
                'storekeeper'   => 'أمين مخزن',
                'stock_auditor' => 'مسؤول جرد',
                'auditor'       => 'مدقق',
                'user'          => 'موظف مستفيد',
            ];

            $kw = '%' . $q . '%';
            $this->db->query("SELECT id, name, email, role
                              FROM users
                              WHERE name LIKE :q1 OR email LIKE :q2
                              ORDER BY name ASC
                              LIMIT 5");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':q2', $kw);

            $canEditUser = function_exists('can') ? can('users.edit') : (function_exists('isSuperAdmin') && isSuperAdmin());

            foreach ($this->db->resultSet() ?: [] as $u) {
                $rawRole = (string)($u->role ?? 'user');
                $items[] = [
                    'title'    => (string)($u->name ?? 'مستخدم'),
                    'subtitle' => (string)($u->email ?? ''),
                    'badge'    => $roleLabels[$rawRole] ?? $rawRole,
                    'url'      => $canEditUser
                        ? 'index.php?page=users/edit&id=' . (int)$u->id
                        : 'index.php?page=users/index',
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }
}