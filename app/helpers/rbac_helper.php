<?php

if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
    require_once APPROOT . '/models/RolePermission.php';
}

if (!function_exists('normalizedUserRole')) {
    function normalizedUserRole(): string
    {
        $raw = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
        return RolePermission::normalizeRoleSlug($raw);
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
    function requireCan(string $permKey, string $fallbackPage = 'dashboard/index'): void
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        if (!can($permKey)) {
            if (function_exists('flash')) {
                flash('access_denied', 'عذراً، لا تملك الصلاحية المطلوبة (' . $permKey . ')', 'alert alert-danger');
            }
            if (function_exists('redirect')) {
                redirect('index.php?page=' . ltrim($fallbackPage, '/'));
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