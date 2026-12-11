<?php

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

        $role    = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
        $isAdmin = in_array(mb_strtolower(trim($role)), ['superadmin', 'super_admin', 'manager'], true);

        $groups = [];

        // 1) البحث في الأصول / الأجهزة
        $assets = $this->searchAssets($q);
        if (!empty($assets)) {
            $groups[] = [
                'title' => 'الأصول والأجهزة',
                'icon'  => 'bi-pc-display',
                'items' => $assets,
            ];
        }

        // 2) البحث في قطع الغيار
        $parts = $this->searchSpareParts($q);
        if (!empty($parts)) {
            $groups[] = [
                'title' => 'قطع الغيار',
                'icon'  => 'bi-tools',
                'items' => $parts,
            ];
        }

        // 3) البحث في التذاكر
        $tickets = $this->searchTickets($q);
        if (!empty($tickets)) {
            $groups[] = [
                'title' => 'تذاكر الدعم الفني',
                'icon'  => 'bi-ticket-perforated',
                'items' => $tickets,
            ];
        }

        // 4) البحث في المواقع
        $locations = $this->searchLocations($q);
        if (!empty($locations)) {
            $groups[] = [
                'title' => 'المواقع والمعامل',
                'icon'  => 'bi-geo-alt',
                'items' => $locations,
            ];
        }

        // 5) البحث في الموظفين (للمديرين فقط)
        if ($isAdmin) {
            $users = $this->searchUsers($q);
            if (!empty($users)) {
                $groups[] = [
                    'title' => 'الموظفين',
                    'icon'  => 'bi-people',
                    'items' => $users,
                ];
            }
        }

        echo json_encode(['ok' => true, 'groups' => $groups], JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function searchAssets(string $q): array
    {
        $items = [];
        try {
            $kw = '%' . $q . '%';
            $this->db->query("SELECT id, asset_tag, brand, model, type, serial_no, status
                              FROM assets
                              WHERE asset_tag LIKE :q1
                                 OR serial_no LIKE :q2
                                 OR brand LIKE :q3
                                 OR model LIKE :q4
                                 OR type LIKE :q5
                                 OR mac_address LIKE :q6
                              ORDER BY id DESC
                              LIMIT 6");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':q2', $kw);
            $this->db->bind(':q3', $kw);
            $this->db->bind(':q4', $kw);
            $this->db->bind(':q5', $kw);
            $this->db->bind(':q6', $kw);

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
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : $c['Field'], $this->db->resultSet() ?: []);
            $titleCol = in_array('subject', $cols, true) ? 'subject' : (in_array('title', $cols, true) ? 'title' : 'id');

            $cleanId = (int)ltrim($q, '#');
            $kw      = '%' . $q . '%';

            $this->db->query("SELECT id, `{$titleCol}` AS subj, status
                              FROM tickets
                              WHERE `{$titleCol}` LIKE :q1 OR id = :tid
                              ORDER BY id DESC
                              LIMIT 6");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':tid', $cleanId);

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

    private function searchLocations(string $q): array
    {
        $items = [];
        try {
            $this->db->query("SHOW COLUMNS FROM `locations`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : $c['Field'], $this->db->resultSet() ?: []);
            $nameCol = in_array('name_ar', $cols, true) ? 'name_ar' : 'name';
            $hasEn   = in_array('name_en', $cols, true);

            $kw = '%' . $q . '%';
            $sql = $hasEn
                ? "SELECT id, `{$nameCol}` AS loc_name, name_en FROM locations WHERE `{$nameCol}` LIKE :q1 OR name_en LIKE :q2 LIMIT 5"
                : "SELECT id, `{$nameCol}` AS loc_name FROM locations WHERE `{$nameCol}` LIKE :q1 LIMIT 5";

            $this->db->query($sql);
            $this->db->bind(':q1', $kw);
            if ($hasEn) {
                $this->db->bind(':q2', $kw);
            }

            foreach ($this->db->resultSet() ?: [] as $l) {
                $items[] = [
                    'title'    => (string)($l->loc_name ?? ('موقع #' . $l->id)),
                    'subtitle' => (string)($l->name_en ?? 'موقع / معمل'),
                    'badge'    => 'موقع',
                    'url'      => 'index.php?page=locations/edit&id=' . (int)$l->id,
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }

    private function searchUsers(string $q): array
    {
        $items = [];
        try {
            $kw = '%' . $q . '%';
            $this->db->query("SELECT id, name, email, role
                              FROM users
                              WHERE name LIKE :q1 OR email LIKE :q2
                              ORDER BY name ASC
                              LIMIT 5");
            $this->db->bind(':q1', $kw);
            $this->db->bind(':q2', $kw);

            foreach ($this->db->resultSet() ?: [] as $u) {
                $items[] = [
                    'title'    => (string)($u->name ?? 'مستخدم'),
                    'subtitle' => (string)($u->email ?? ''),
                    'badge'    => (string)($u->role ?? ''),
                    'url'      => 'index.php?page=users/edit&id=' . (int)$u->id,
                ];
            }
        } catch (Throwable $e) {}
        return $items;
    }
}