<?php

/**
 * تحميل RolePermission عند الحاجة. كل دالة بهالملف معرّفة بحارسها الخاص
 * على المستوى الأعلى، فتعريف أي دالة من قبل (مثل isSuperAdmin من
 * session_helper) ما يمنع تعريف الباقي. ولو الكلاس مو موجود أصلاً،
 * الدوال تقفل على نفسها (منع/تقييد) بدل ما تفتح أو تنهار.
 */
if (!function_exists('rbacRolePermissionAvailable')) {
    function rbacRolePermissionAvailable(): bool
    {
        if (!class_exists('RolePermission') && defined('APPROOT')
            && is_file(APPROOT . '/models/RolePermission.php')) {
            require_once APPROOT . '/models/RolePermission.php';
        }
        return class_exists('RolePermission');
    }
}

rbacRolePermissionAvailable();

if (!function_exists('normalizedUserRole')) {
    function normalizedUserRole(): string
    {
        $raw = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
        if (rbacRolePermissionAvailable()) {
            return RolePermission::normalizeRoleSlug($raw);
        }
        // بدون الكلاس: نفس توحيد normalizeRoleSlug، عشان عزل الأقسام
        // والمحاضر يظل شايف الدور الحقيقي وما ينفتح على قسم ثاني
        $role = mb_strtolower(trim((string)$raw));
        if ($role === 'super_admin' || $role === 'superadmin') {
            return 'superadmin';
        }
        return $role !== '' ? $role : 'user';
    }
}

if (!function_exists('roleDisplayName')) {
    /**
     * اسم الدور للعرض بلغة الواجهة بس، بدون slug بين قوسين.
     * الجاهز من ملفات اللغة، والمخصص: بالإنجليزي name_en إن وجد
     * وإلا slug منظف ومقروء، وبالعربي name_ar. القيمة المخزنة ثابتة.
     */
    function roleDisplayName($role, ?string $nameAr = null, ?string $nameEn = null, ?string $lang = null): string
    {
        if (is_object($role)) {
            $nameAr = $nameAr ?? (isset($role->name_ar) ? (string)$role->name_ar : null);
            $nameEn = $nameEn ?? (isset($role->name_en) ? (string)$role->name_en : null);
            $role = $role->slug ?? $role->role ?? 'user';
        } elseif (is_array($role)) {
            $nameAr = $nameAr ?? (isset($role['name_ar']) ? (string)$role['name_ar'] : null);
            $nameEn = $nameEn ?? (isset($role['name_en']) ? (string)$role['name_en'] : null);
            $role = $role['slug'] ?? $role['role'] ?? 'user';
        }

        $lang = in_array($lang, ['ar', 'en'], true) ? $lang
            : (function_exists('currentLang') ? currentLang() : 'ar');
        if (!in_array($lang, ['ar', 'en'], true)) {
            $lang = 'ar';
        }

        $slug = rbacRolePermissionAvailable()
            ? RolePermission::normalizeRoleSlug((string)$role)
            : mb_strtolower(trim((string)$role));
        if ($slug === 'super_admin') {
            $slug = 'superadmin';
        }
        if ($slug === '') {
            $slug = 'user';
        }

        $presetKeys = [
            'superadmin' => 'users_role_super_general',
            'admin' => 'users_role_super_admin',
            'manager' => 'users_role_manager_it',
            'labs_manager' => 'users_role_labs_manager',
            'classrooms_manager' => 'users_role_classrooms_manager',
            'warehouses_offices_manager' => 'users_role_warehouses_offices_manager',
            'lecturer' => 'users_role_lecturer',
            'technician' => 'users_role_technician',
            'storekeeper' => 'users_role_storekeeper',
            'stock_auditor' => 'users_role_stock_auditor',
            'auditor' => 'users_role_auditor',
            'user' => 'users_role_user_fallback',
            'employee' => 'users_role_user_fallback',
        ];
        if (isset($presetKeys[$slug])) {
            $key = $presetKeys[$slug];
            $label = '';
            if (function_exists('langStrings')) {
                $label = trim((string)(langStrings($lang)[$key] ?? ''));
            }
            if ($label === '' && $lang === (function_exists('currentLang') ? currentLang() : 'ar')
                && function_exists('t')) {
                $label = trim(t($key));
            }
            if ($label !== '' && $label !== $key) {
                return $label;
            }
        }

        // تنظيف الاسم من slug/ترجمة ملحقة بين قوسين بأي لغة
        $cleanName = static function (?string $name) use ($slug): string {
            $name = trim((string)$name);
            while (preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u', $name, $m) === 1) {
                $main = trim($m[1]);
                $inner = trim($m[2]);
                if ($main === '') {
                    break;
                }
                $innerIsSlug = mb_strtolower(str_replace(' ', '_', $inner)) === $slug
                    || preg_match('/^[A-Za-z][A-Za-z0-9_ -]*$/', $inner) === 1;
                $innerOtherScript = (preg_match('/\p{Arabic}/u', $main) === 1 && preg_match('/[A-Za-z]/', $inner) === 1)
                    || (preg_match('/[A-Za-z]/', $main) === 1 && preg_match('/\p{Arabic}/u', $inner) === 1);
                if (!$innerIsSlug && !$innerOtherScript) {
                    break;
                }
                $name = $main;
            }
            return mb_strtolower($name) === $slug ? '' : $name;
        };
        $hasArabic = static fn(string $name): bool => preg_match('/\p{Arabic}/u', $name) === 1;
        $hasLatin = static fn(string $name): bool => preg_match('/[A-Za-z]/', $name) === 1;

        // المرشح المناسب للغة: بالإنجليزي ما نعرض اسمًا عربيًا،
        // وبالعربي ما نعرض اسمًا إنجليزيًا، لو فيه بديل أنظف
        $pick = static function (?string $primary, ?string $secondary) use ($lang, $cleanName, $hasArabic, $hasLatin): string {
            foreach ([$primary, $secondary] as $candidate) {
                $label = $cleanName($candidate);
                if ($label === '') {
                    continue;
                }
                if ($lang === 'en' && $hasArabic($label)) {
                    continue;
                }
                if ($lang === 'ar' && $hasLatin($label) && !$hasArabic($label)) {
                    continue;
                }
                return $label;
            }
            return '';
        };

        $label = $lang === 'en' ? $pick($nameEn, $nameAr) : $pick($nameAr, $nameEn);
        if ($label !== '') {
            return $label;
        }

        static $dbNames = [];
        if (!array_key_exists($slug, $dbNames)) {
            $dbNames[$slug] = ['ar' => null, 'en' => null];
            if (rbacRolePermissionAvailable()) {
                try {
                    $row = (new RolePermission())->getRoleBySlug($slug);
                    if ($row) {
                        $dbNames[$slug] = [
                            'ar' => isset($row->name_ar) ? (string)$row->name_ar : null,
                            'en' => isset($row->name_en) ? (string)$row->name_en : null,
                        ];
                    }
                } catch (Throwable $e) {
                    $dbNames[$slug] = ['ar' => null, 'en' => null];
                }
            }
        }
        $label = $lang === 'en'
            ? $pick($dbNames[$slug]['en'], $dbNames[$slug]['ar'])
            : $pick($dbNames[$slug]['ar'], $dbNames[$slug]['en']);
        if ($label !== '') {
            return $label;
        }

        if ($lang === 'en') {
            // slug مقروء: custom_manager -> Custom Manager
            $human = trim((string)preg_replace('/\s+/', ' ', str_replace(['_', '-'], ' ', $slug)));
            return $human !== '' ? ucwords($human) : 'Employee';
        }
        return $slug;
    }
}

if (!function_exists('isLecturer')) {
    /** دور المحاضر/الدكتور: بلاغات وحجوزات شخصية بس */
    function isLecturer(): bool
    {
        return normalizedUserRole() === 'lecturer';
    }
}

if (!function_exists('isSuperAdmin')) {
    function isSuperAdmin(): bool
    {
        return normalizedUserRole() === 'superadmin';
    }
}

/**
 * الدالة الذهبية الموحدة للتحقق من الصلاحية (تحمي الأزرار والصفحات معاً)
 */
if (!function_exists('can')) {
    function can(string $permKey): bool
    {
        if (empty($_SESSION['user_id'])) {
            return false;
        }
        if (!rbacRolePermissionAvailable()) {
            return false;
        }
        if (isSuperAdmin()) {
            return true;
        }
        try {
            $uid  = (int)($_SESSION['user_id'] ?? 0);
            $role = normalizedUserRole();
            return (new RolePermission())->userCan($uid, $role, $permKey);
        } catch (Throwable $e) {
            return false;
        }
    }
}

/**
 * حماية الصفحة أو الإجراء داخل الكنترولر
 */
if (!function_exists('requireCan')) {
    function requireCan(string $permKey, string $fallbackPage = 'dashboard/index', array $fallbackParams = []): void
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        if (!can($permKey)) {
            if (function_exists('flash')) {
                flash('access_denied', 'عذراً، لا تملك الصلاحية المطلوبة (' . $permKey . ')', 'alert alert-danger');
            }
            if (function_exists('redirect')) {
                redirect(url(ltrim($fallbackPage, '/'), $fallbackParams));
            }
            exit;
        }
    }
}

/**
 * إرجاع قائمة المواقع المسموحة للمستخدم الحالي:
 * null = كل المواقع | [] = أصوله وتذاكره فقط | [1, 2, ...] = مواقع محددة وفروعها
 */
if (!function_exists('getAllowedLocationIds')) {
    function getAllowedLocationIds(): ?array
    {
        if (!rbacRolePermissionAvailable()) {
            return [];
        }
        if (isSuperAdmin()) {
            return null;
        }
        try {
            return (new RolePermission())->getExpandedLocationIdsForRole(normalizedUserRole());
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('canAccessLocation')) {
    function canAccessLocation(?int $locationId): bool
    {
        $allowed = getAllowedLocationIds();
        if ($allowed === null) {
            return true;
        }
        if (empty($allowed)) {
            return false;
        }
        return in_array((int)$locationId, $allowed, true);
    }
}

if (!function_exists('rbacAssetScopeSql')) {
    /**
     * توليد شرط SQL لتقييد الأصول حسب نطاق المواقع أو العهدة الشخصية
     */
    function rbacAssetScopeSql(string $alias = 'a', array &$params = [], string $prefix = 'rb_a'): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            $alias = 'a';
        }
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'rb_a';
        $allowedLocs = getAllowedLocationIds();
        if ($allowedLocs === null) {
            return '';
        }

        $uid   = (int)($_SESSION['user_id'] ?? 0);
        $pUser = ':' . $prefix . '_uid';
        $params[$pUser] = $uid;

        if (empty($allowedLocs)) {
            return " AND {$alias}.assigned_to = {$pUser} ";
        }

        $placeholders = [];
        foreach (array_values(array_unique(array_map('intval', $allowedLocs))) as $i => $lid) {
            $key = ':' . $prefix . '_loc' . $i;
            $placeholders[] = $key;
            $params[$key] = $lid;
        }
        return " AND ({$alias}.location_id IN (" . implode(',', $placeholders) . ") OR {$alias}.assigned_to = {$pUser}) ";
    }
}

if (!function_exists('rbacTicketScopeSql')) {
    /**
     * توليد شرط SQL لتقييد التذاكر (يدعم location_id في التذكرة أو عبر الجهاز المرتبط asset_id)
     */
    function rbacTicketScopeSql(
        string $ticketAlias = 't',
        array &$params = [],
        string $prefix = 'rb_t',
        bool $assetJoined = false,
        string $assetAlias = 'a',
        bool $ticketHasLocationCol = false
    ): string {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $ticketAlias)) {
            $ticketAlias = 't';
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $assetAlias)) {
            $assetAlias = 'a';
        }
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'rb_t';
        $allowedLocs = getAllowedLocationIds();
        if ($allowedLocs === null) {
            return '';
        }

        $uid   = (int)($_SESSION['user_id'] ?? 0);
        $pUid1 = ':' . $prefix . '_u1';
        $pUid2 = ':' . $prefix . '_u2';
        $params[$pUid1] = $uid;
        $params[$pUid2] = $uid;

        // فحص أعمدة التذاكر المتاحة (created_by أو user_id)
        $ownerExpr = "({$ticketAlias}.created_by = {$pUid1} OR {$ticketAlias}.assigned_to = {$pUid2})";

        if (empty($allowedLocs)) {
            return " AND {$ownerExpr} ";
        }

        $cleanLocs = array_values(array_unique(array_map('intval', $allowedLocs)));
        $inList = function (string $tag) use (&$params, $prefix, $cleanLocs): string {
            $placeholders = [];
            foreach ($cleanLocs as $i => $lid) {
                $key = ':' . $prefix . '_' . $tag . $i;
                $placeholders[] = $key;
                $params[$key] = $lid;
            }
            return implode(',', $placeholders);
        };
        $locConds = [];

        if ($ticketHasLocationCol) {
            $locConds[] = "{$ticketAlias}.location_id IN (" . $inList('tloc') . ")";
        }
        if ($assetJoined) {
            $locConds[] = "{$assetAlias}.location_id IN (" . $inList('aloc') . ")";
        } else {
            $locConds[] = "EXISTS (SELECT 1 FROM assets _rba WHERE _rba.id = {$ticketAlias}.asset_id AND _rba.location_id IN (" . $inList('aloc') . "))";
        }

        $locSql = implode(' OR ', $locConds);
        return " AND ({$locSql} OR {$ownerExpr}) ";
    }
}

if (!function_exists('canAccessAssetRow')) {
    /**
     * التحقق من أحقية عرض/فتح سجل جهاز واحد
     */
    function canAccessAssetRow($asset): bool
    {
        if (!$asset) return false;
        $allowedLocs = getAllowedLocationIds();
        if ($allowedLocs === null) return true;

        $uid        = (int)($_SESSION['user_id'] ?? 0);
        $assignedTo = (int)(is_object($asset) ? ($asset->assigned_to ?? 0) : ($asset['assigned_to'] ?? 0));
        $locId      = (int)(is_object($asset) ? ($asset->location_id ?? 0) : ($asset['location_id'] ?? 0));

        if ($uid > 0 && $assignedTo === $uid) {
            return true;
        }
        if (!empty($allowedLocs) && $locId > 0 && in_array($locId, array_map('intval', $allowedLocs), true)) {
            return true;
        }
        return false;
    }
}

if (!function_exists('canAccessTicketRow')) {
    /**
     * التحقق من أحقية عرض/فتح تذكرة واحدة
     */
    function canAccessTicketRow($ticket): bool
    {
        if (!$ticket) return false;
        $allowedLocs = getAllowedLocationIds();
        if ($allowedLocs === null) return true;

        $uid        = (int)($_SESSION['user_id'] ?? 0);
        $createdBy  = (int)(is_object($ticket) ? ($ticket->created_by ?? ($ticket->user_id ?? 0)) : ($ticket['created_by'] ?? ($ticket['user_id'] ?? 0)));
        $requestedFor = (int)(is_object($ticket) ? ($ticket->requested_for_user_id ?? 0) : ($ticket['requested_for_user_id'] ?? 0));
        $assignedTo = (int)(is_object($ticket) ? ($ticket->assigned_to ?? 0) : ($ticket['assigned_to'] ?? 0));
        $locId      = (int)(is_object($ticket) ? ($ticket->location_id ?? ($ticket->asset_location_id ?? 0)) : ($ticket['location_id'] ?? ($ticket['asset_location_id'] ?? 0)));

        if ($uid > 0 && ($createdBy === $uid || $requestedFor === $uid || $assignedTo === $uid)) {
            return true;
        }
        if (!empty($allowedLocs)) {
            $allowed = array_map('intval', $allowedLocs);
            if ($locId > 0 && in_array($locId, $allowed, true)) {
                return true;
            }
            // أماكن التذكرة (معمل/قاعة): موقع أي مكان ضمن النطاق يكفي
            $placeLocIds = [
                (int)(is_object($ticket) ? ($ticket->lab_location_id ?? 0) : ($ticket['lab_location_id'] ?? 0)),
                (int)(is_object($ticket) ? ($ticket->classroom_location_id ?? 0) : ($ticket['classroom_location_id'] ?? 0)),
            ];
            $places = is_object($ticket) ? ($ticket->places ?? []) : ($ticket['places'] ?? []);
            if (is_array($places)) {
                foreach ($places as $place) {
                    $placeLocIds[] = (int)(is_object($place) ? ($place->location_id ?? 0) : (is_array($place) ? ($place['location_id'] ?? 0) : 0));
                }
            }
            foreach ($placeLocIds as $placeLocId) {
                if ($placeLocId > 0 && in_array($placeLocId, $allowed, true)) {
                    return true;
                }
            }
        }
        return false;
    }
}
