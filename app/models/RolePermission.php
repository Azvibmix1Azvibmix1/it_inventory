<?php

class RolePermission
{
    private $db;
    private static bool $booted = false;
    private static array $permCache = [];
    private static array $scopeCache = [];

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTablesAndSeed();
    }

    /**
     * توحيد مسمى المشرف العام (superadmin / super_admin)
     */
    public static function normalizeRoleSlug(?string $role): string
    {
        $r = mb_strtolower(trim((string)$role));
        if ($r === 'super_admin' || $r === 'superadmin') {
            return 'superadmin';
        }
        return $r !== '' ? $r : 'user';
    }

    public function ensureTablesAndSeed(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        try {
            // 1) جدول الأدوار
            $this->db->query("CREATE TABLE IF NOT EXISTS `roles` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `slug` VARCHAR(60) NOT NULL,
                `name_ar` VARCHAR(120) NOT NULL,
                `description` VARCHAR(255) NULL,
                `scope_mode` VARCHAR(20) NOT NULL DEFAULT 'all',
                `is_system` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uniq_role_slug` (`slug`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $this->db->execute();

            // 2) جدول تعريف الصلاحيات (ترقية آمنة إن كان موجوداً مسبقاً)
            $this->db->query("CREATE TABLE IF NOT EXISTS `permissions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `perm_key` VARCHAR(100) NOT NULL,
                `module` VARCHAR(60) NOT NULL,
                `action_key` VARCHAR(60) NOT NULL,
                `label_ar` VARCHAR(120) NOT NULL,
                `is_dangerous` TINYINT(1) NOT NULL DEFAULT 0,
                UNIQUE KEY `uniq_perm_key` (`perm_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $this->db->execute();

            $this->ensureColumn('permissions', 'perm_key', "VARCHAR(100) NULL");
            $this->ensureColumn('permissions', 'module', "VARCHAR(60) NULL");
            $this->ensureColumn('permissions', 'action_key', "VARCHAR(60) NULL");
            $this->ensureColumn('permissions', 'label_ar', "VARCHAR(120) NULL");
            $this->ensureColumn('permissions', 'is_dangerous', "TINYINT(1) NOT NULL DEFAULT 0");

            // 3) جدول ربط الدور بالصلاحيات
            $this->db->query("CREATE TABLE IF NOT EXISTS `role_permissions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `role_slug` VARCHAR(60) NOT NULL,
                `perm_key` VARCHAR(100) NOT NULL,
                UNIQUE KEY `uniq_role_perm` (`role_slug`, `perm_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $this->db->execute();

            $this->ensureColumn('role_permissions', 'role_slug', "VARCHAR(60) NULL");
            $this->ensureColumn('role_permissions', 'perm_key', "VARCHAR(100) NULL");

            // 4) جدول الاستثناءات الفردية للمستخدمين
            $this->db->query("CREATE TABLE IF NOT EXISTS `user_permissions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `perm_key` VARCHAR(100) NOT NULL,
                `effect` ENUM('allow','deny') NOT NULL DEFAULT 'allow',
                `expires_at` DATETIME NULL,
                `reason` VARCHAR(255) NULL,
                `granted_by` INT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uniq_user_perm` (`user_id`, `perm_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $this->db->execute();

            $this->ensureColumn('user_permissions', 'perm_key', "VARCHAR(100) NULL");
            $this->ensureColumn('user_permissions', 'effect', "VARCHAR(10) NOT NULL DEFAULT 'allow'");
            $this->ensureColumn('user_permissions', 'expires_at', "DATETIME NULL");
            $this->ensureColumn('user_permissions', 'reason', "VARCHAR(255) NULL");

            // 5) جدول نطاق المواقع لكل دور
            $this->db->query("CREATE TABLE IF NOT EXISTS `role_location_scopes` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `role_slug` VARCHAR(60) NOT NULL,
                `location_id` INT NOT NULL,
                UNIQUE KEY `uniq_role_loc` (`role_slug`, `location_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $this->db->execute();

            // توحيد ترميز الجداول الخمسة إلى utf8mb4_general_ci لتتطابق مع جدول users وبقية جداول النظام
            foreach (['roles', 'permissions', 'role_permissions', 'user_permissions', 'role_location_scopes'] as $tbl) {
                try {
                    $this->db->query("ALTER TABLE `{$tbl}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
                    $this->db->execute();
                } catch (Throwable $e) {}
            }

            // زراعة الصلاحيات والأدوار الافتراضية مرة واحدة عند التهيئة
            $this->db->query("SELECT COUNT(*) AS cnt FROM `roles`");
            $rCnt = (int)($this->db->single()->cnt ?? 0);
            if ($rCnt === 0) {
                $this->seedDefaults();
            }
        } catch (Throwable $e) {}
    }

    private function ensureColumn(string $table, string $col, string $definition): void
    {
        try {
            $this->db->query("SHOW COLUMNS FROM `{$table}`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''), $this->db->resultSet() ?: []);
            if (!in_array($col, $cols, true)) {
                $this->db->query("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$definition}");
                $this->db->execute();
            }
        } catch (Throwable $e) {}
    }

    /**
     * تعريف وحدات النظام وصلاحياتها القياسية والخاصة
     */
    public static function modulesCatalog(): array
    {
        return [
            'assets' => [
                'label'   => 'الأصول والعُهد',
                'icon'    => 'bi-pc-display',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => ['assign' => 'تعيين عهدة'],
                'danger'  => ['delete'],
            ],
            'tickets' => [
                'label'   => 'التذاكر',
                'icon'    => 'bi-ticket-perforated',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => ['assign' => 'إسناد وإغلاق'],
                'danger'  => ['delete'],
            ],
            'spare_parts' => [
                'label'   => 'قطع الغيار',
                'icon'    => 'bi-tools',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => ['adjust' => 'صرف وتوريد'],
                'danger'  => ['delete'],
            ],
            'licenses' => [
                'label'   => 'التراخيص',
                'icon'    => 'bi-patch-check',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => ['assign' => 'تفعيل وسحب مقعد'],
                'danger'  => ['delete'],
            ],
            'stocktake' => [
                'label'   => 'الجرد بالمسح',
                'icon'    => 'bi-qr-code-scan',
                'crud'    => ['view' => 'عرض', 'create' => 'بدء جلسة', 'edit' => 'مسح QR', 'delete' => 'حذف'],
                'special' => ['complete' => 'إكمال واعتماد الجرد'],
                'danger'  => ['delete', 'complete'],
            ],
            'import' => [
                'label'   => 'الاستيراد الجماعي',
                'icon'    => 'bi-file-earmark-spreadsheet',
                'crud'    => ['view' => 'عرض', 'create' => 'رفع ومعاينة'],
                'special' => ['commit' => 'اعتماد الاستيراد'],
                'danger'  => ['commit'],
            ],
            'reports' => [
                'label'   => 'التقارير والتدقيق',
                'icon'    => 'bi-bar-chart-line',
                'crud'    => ['view' => 'عرض التقارير والسجل'],
                'special' => ['export' => 'تصدير Excel'],
                'danger'  => [],
            ],
            'locations' => [
                'label'   => 'المواقع والمعامل',
                'icon'    => 'bi-geo-alt',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => [],
                'danger'  => ['delete'],
            ],
            'users' => [
                'label'   => 'المستخدمون',
                'icon'    => 'bi-people',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => [],
                'danger'  => ['delete'],
            ],
            'settings' => [
                'label'   => 'الإعدادات والصلاحيات',
                'icon'    => 'bi-gear',
                'crud'    => ['view' => 'عرض', 'edit' => 'تعديل الإعدادات'],
                'special' => ['roles' => 'إدارة الأدوار والصلاحيات'],
                'danger'  => ['edit', 'roles'],
            ],
        ];
    }

    public static function allPermissionKeys(): array
    {
        $keys = [];
        foreach (self::modulesCatalog() as $mod => $def) {
            foreach ($def['crud'] as $act => $lbl) {
                $keys[] = "{$mod}.{$act}";
            }
            foreach ($def['special'] as $act => $lbl) {
                $keys[] = "{$mod}.{$act}";
            }
        }
        return $keys;
    }

    private function seedDefaults(): void
    {
        // 1) زراعة جميع مفاتيح الصلاحيات
        foreach (self::modulesCatalog() as $mod => $def) {
            $dangerList = $def['danger'] ?? [];
            foreach (array_merge($def['crud'], $def['special']) as $act => $lbl) {
                $pKey = "{$mod}.{$act}";
                $isDanger = in_array($act, $dangerList, true) ? 1 : 0;
                $this->db->query("INSERT IGNORE INTO `permissions` (perm_key, module, action_key, label_ar, is_dangerous)
                                  VALUES (:pk, :mod, :act, :lbl, :dng)");
                $this->db->bind(':pk', $pKey);
                $this->db->bind(':mod', $mod);
                $this->db->bind(':act', $act);
                $this->db->bind(':lbl', $lbl);
                $this->db->bind(':dng', $isDanger);
                $this->db->execute();
            }
        }

        // 2) زراعة الأدوار الجاهزة
        $presets = [
            ['superadmin', 'مشرف عام', 'صلاحيات كاملة على كافة وحدات وإعدادات النظام', 'all', 1],
            ['manager', 'مدير تقنية', 'إدارة العمليات اليومية والأصول والتراخيص والتقارير', 'all', 1],
            ['technician', 'فني دعم', 'معالجة التذاكر وصيانة الأصول المحددة له', 'own', 1],
            ['storekeeper', 'أمين مخزن', 'إدارة قطع الغيار وحركات الصرف والتوريد', 'all', 1],
            ['stock_auditor', 'مسؤول جرد', 'فتح جلسات الجرد بالمسح واعتمادها دون صلاحية الحذف', 'all', 1],
            ['auditor', 'مدقق', 'اطلاع فقط على كافة البيانات والتقارير وسجل التدقيق', 'all', 1],
            ['user', 'موظف مستفيد', 'عرض عهدته الشخصية ورفع ومتابعة تذاكره فقط', 'own', 1],
        ];

        foreach ($presets as [$slug, $name, $desc, $scope, $sys]) {
            $this->db->query("INSERT IGNORE INTO `roles` (slug, name_ar, description, scope_mode, is_system)
                              VALUES (:slug, :name, :desc, :scope, :sys)");
            $this->db->bind(':slug', $slug);
            $this->db->bind(':name', $name);
            $this->db->bind(':desc', $desc);
            $this->db->bind(':scope', $scope);
            $this->db->bind(':sys', $sys);
            $this->db->execute();
        }

        // 3) زراعة صلاحيات كل دور جاهز
        $allKeys = self::allPermissionKeys();
        $rolePermsMap = [
            'superadmin' => $allKeys,
            'manager' => array_values(array_filter($allKeys, fn($k) => $k !== 'settings.roles')),
            'technician' => [
                'assets.view', 'assets.edit',
                'tickets.view', 'tickets.create', 'tickets.edit', 'tickets.assign',
                'spare_parts.view', 'spare_parts.adjust',
                'licenses.view',
                'stocktake.view', 'stocktake.edit',
            ],
            'storekeeper' => [
                'spare_parts.view', 'spare_parts.create', 'spare_parts.edit', 'spare_parts.adjust',
                'assets.view', 'reports.view', 'reports.export',
            ],
            'stock_auditor' => [
                'assets.view',
                'stocktake.view', 'stocktake.create', 'stocktake.edit', 'stocktake.complete',
                'reports.view', 'reports.export',
            ],
            'auditor' => [
                'assets.view', 'tickets.view', 'spare_parts.view', 'licenses.view',
                'stocktake.view', 'reports.view', 'reports.export', 'locations.view', 'users.view',
            ],
            'user' => [
                'assets.view', 'tickets.view', 'tickets.create',
            ],
        ];

        foreach ($rolePermsMap as $slug => $perms) {
            $this->replaceRolePermissions($slug, $perms);
        }
    }

    public function getRoles(): array
    {
        $this->db->query("SELECT r.*,
                                 (SELECT COUNT(*) FROM role_permissions rp
                                  WHERE rp.role_slug COLLATE utf8mb4_general_ci = r.slug COLLATE utf8mb4_general_ci) AS perms_count,
                                 (SELECT COUNT(*) FROM users u
                                  WHERE LOWER(REPLACE(COALESCE(u.role,'user'),'_','')) COLLATE utf8mb4_general_ci = REPLACE(r.slug,'_','') COLLATE utf8mb4_general_ci) AS users_count
                          FROM roles r
                          ORDER BY r.is_system DESC, r.id ASC");
        return $this->db->resultSet() ?: [];
    }

    public function getRoleBySlug(string $slug)
    {
        $slug = self::normalizeRoleSlug($slug);
        $this->db->query("SELECT * FROM roles WHERE slug = :slug LIMIT 1");
        $this->db->bind(':slug', $slug);
        return $this->db->single();
    }

    public function getRolePermissionKeys(string $slug): array
    {
        $slug = self::normalizeRoleSlug($slug);
        if (isset(self::$permCache[$slug])) {
            return self::$permCache[$slug];
        }

        if ($slug === 'superadmin') {
            self::$permCache[$slug] = self::allPermissionKeys();
            return self::$permCache[$slug];
        }

        try {
            $this->db->query("SELECT perm_key FROM role_permissions WHERE role_slug = :slug AND perm_key IS NOT NULL");
            $this->db->bind(':slug', $slug);
            $rows = $this->db->resultSet() ?: [];
            self::$permCache[$slug] = array_values(array_unique(array_map(fn($r) => (string)$r->perm_key, $rows)));
        } catch (Throwable $e) {
            self::$permCache[$slug] = [];
        }

        return self::$permCache[$slug];
    }

    public function replaceRolePermissions(string $slug, array $permKeys): void
    {
        $slug = self::normalizeRoleSlug($slug);
        $validKeys = array_intersect(array_unique($permKeys), self::allPermissionKeys());

        $this->db->query("DELETE FROM role_permissions WHERE role_slug = :slug");
        $this->db->bind(':slug', $slug);
        $this->db->execute();

        foreach ($validKeys as $pk) {
            $this->db->query("INSERT IGNORE INTO role_permissions (role_slug, perm_key) VALUES (:slug, :pk)");
            $this->db->bind(':slug', $slug);
            $this->db->bind(':pk', $pk);
            $this->db->execute();
        }

        unset(self::$permCache[$slug]);
    }

    public function getRoleScope(string $slug): array
    {
        $slug = self::normalizeRoleSlug($slug);
        if ($slug === 'superadmin') {
            return ['mode' => 'all', 'location_ids' => []];
        }

        $role = $this->getRoleBySlug($slug);
        $mode = $role ? (string)($role->scope_mode ?? 'all') : 'all';

        $locIds = [];
        if ($mode === 'locations') {
            $this->db->query("SELECT location_id FROM role_location_scopes WHERE role_slug = :slug");
            $this->db->bind(':slug', $slug);
            $locIds = array_map(fn($r) => (int)$r->location_id, $this->db->resultSet() ?: []);
        }

        return ['mode' => $mode, 'location_ids' => $locIds];
    }

    public function saveRoleScope(string $slug, string $mode, array $locationIds): void
    {
        $slug = self::normalizeRoleSlug($slug);
        $mode = in_array($mode, ['all', 'locations', 'own'], true) ? $mode : 'all';

        $this->db->query("UPDATE roles SET scope_mode = :m WHERE slug = :slug");
        $this->db->bind(':m', $mode);
        $this->db->bind(':slug', $slug);
        $this->db->execute();

        $this->db->query("DELETE FROM role_location_scopes WHERE role_slug = :slug");
        $this->db->bind(':slug', $slug);
        $this->db->execute();

        if ($mode === 'locations') {
            foreach (array_unique(array_map('intval', $locationIds)) as $lid) {
                if ($lid > 0) {
                    $this->db->query("INSERT IGNORE INTO role_location_scopes (role_slug, location_id) VALUES (:slug, :lid)");
                    $this->db->bind(':slug', $slug);
                    $this->db->bind(':lid', $lid);
                    $this->db->execute();
                }
            }
        }

        unset(self::$scopeCache[$slug]);
    }

    /**
     * التحقق الموحد من الصلاحية (يدعم الدور + الاستثناءات الفردية المؤقتة)
     */
    public function userCan(int $userId, string $roleSlug, string $permKey): bool
    {
        $slug = self::normalizeRoleSlug($roleSlug);
        if ($slug === 'superadmin') {
            return true;
        }

        // 1) فحص الاستثناء الفردي النشط للمستخدم (إن وجد)
        if ($userId > 0) {
            try {
                $this->db->query("SELECT effect FROM user_permissions
                                  WHERE user_id = :uid AND perm_key = :pk
                                    AND (expires_at IS NULL OR expires_at > NOW())
                                  LIMIT 1");
                $this->db->bind(':uid', $userId);
                $this->db->bind(':pk', $permKey);
                $override = $this->db->single();
                if ($override) {
                    return ($override->effect === 'allow');
                }
            } catch (Throwable $e) {}
        }

        // 2) فحص صلاحيات الدور من قاعدة البيانات
        $rolePerms = $this->getRolePermissionKeys($slug);
        return in_array($permKey, $rolePerms, true);
    }

    /**
     * إرجاع معرفات المواقع المسموحة للدور شاملة الفروع التابعة لها:
     * null = كل المواقع
     * []   = أصوله وتذاكره الشخصية فقط (own)
     * [1,2]= المواقع المحددة وفروعها
     */
    public function getExpandedLocationIdsForRole(string $roleSlug): ?array
    {
        $slug = self::normalizeRoleSlug($roleSlug);
        if (isset(self::$scopeCache[$slug])) {
            return self::$scopeCache[$slug];
        }

        $scope = $this->getRoleScope($slug);
        if ($scope['mode'] === 'all') {
            self::$scopeCache[$slug] = null;
            return null;
        }
        if ($scope['mode'] === 'own') {
            self::$scopeCache[$slug] = [];
            return [];
        }

        $roots = $scope['location_ids'];
        if (empty($roots)) {
            self::$scopeCache[$slug] = [];
            return [];
        }

        // توسيع الشجرة لتشمل كافة المواقع الفرعية تلقائياً
        $expanded = $roots;
        try {
            $this->db->query("SHOW COLUMNS FROM `locations`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''), $this->db->resultSet() ?: []);
            if (in_array('parent_id', $cols, true)) {
                $this->db->query("SELECT id, parent_id FROM `locations`");
                $allLocs = $this->db->resultSet() ?: [];
                $childrenMap = [];
                foreach ($allLocs as $l) {
                    $pid = (int)($l->parent_id ?? 0);
                    $childrenMap[$pid][] = (int)$l->id;
                }
                $queue = $roots;
                while (!empty($queue)) {
                    $curr = array_shift($queue);
                    foreach ($childrenMap[$curr] ?? [] as $childId) {
                        if (!in_array($childId, $expanded, true)) {
                            $expanded[] = $childId;
                            $queue[] = $childId;
                        }
                    }
                }
            }
        } catch (Throwable $e) {}

        self::$scopeCache[$slug] = array_values(array_unique($expanded));
        return self::$scopeCache[$slug];
    }

    public function createRole(string $nameAr, string $description, string $cloneFromSlug = ''): array
    {
        $nameAr = trim($nameAr);
        if ($nameAr === '') {
            return ['ok' => false, 'message' => 'الرجاء إدخال اسم الدور'];
        }

        $slug = 'role_' . substr(bin2hex(random_bytes(4)), 0, 8);
        $sourceRole = $cloneFromSlug !== '' ? $this->getRoleBySlug($cloneFromSlug) : null;
        $scopeMode  = $sourceRole ? (string)($sourceRole->scope_mode ?? 'all') : 'all';

        $this->db->query("INSERT INTO roles (slug, name_ar, description, scope_mode, is_system)
                          VALUES (:slug, :name, :desc, :scope, 0)");
        $this->db->bind(':slug', $slug);
        $this->db->bind(':name', $nameAr);
        $this->db->bind(':desc', trim($description) !== '' ? trim($description) : null);
        $this->db->bind(':scope', $scopeMode);
        $this->db->execute();

        if ($sourceRole) {
            $perms = $this->getRolePermissionKeys($sourceRole->slug);
            $this->replaceRolePermissions($slug, $perms);

            $srcScope = $this->getRoleScope($sourceRole->slug);
            if ($srcScope['mode'] === 'locations' && !empty($srcScope['location_ids'])) {
                $this->saveRoleScope($slug, 'locations', $srcScope['location_ids']);
            }
        }

        return ['ok' => true, 'slug' => $slug, 'message' => "تم إنشاء الدور ({$nameAr}) بنجاح"];
    }

    public function deleteRole(string $slug): array
    {
        $slug = self::normalizeRoleSlug($slug);
        $role = $this->getRoleBySlug($slug);
        if (!$role) {
            return ['ok' => false, 'message' => 'الدور غير موجود'];
        }
        if ((int)($role->is_system ?? 0) === 1 || $slug === 'superadmin') {
            return ['ok' => false, 'message' => 'لا يمكن حذف الأدوار الأساسية للنظام'];
        }

        $this->db->query("SELECT COUNT(*) AS cnt FROM users WHERE LOWER(COALESCE(role,'')) COLLATE utf8mb4_general_ci = :slug");
        $this->db->bind(':slug', $slug);
        if ((int)($this->db->single()->cnt ?? 0) > 0) {
            return ['ok' => false, 'message' => 'لا يمكن حذف الدور لوجود موظفين مرتبطين به حالياً'];
        }

        $this->db->query("DELETE FROM role_permissions WHERE role_slug = :slug");
        $this->db->bind(':slug', $slug);
        $this->db->execute();

        $this->db->query("DELETE FROM role_location_scopes WHERE role_slug = :slug");
        $this->db->bind(':slug', $slug);
        $this->db->execute();

        $this->db->query("DELETE FROM roles WHERE slug = :slug");
        $this->db->bind(':slug', $slug);
        $this->db->execute();

        return ['ok' => true, 'message' => 'تم حذف الدور بنجاح'];
    }
}