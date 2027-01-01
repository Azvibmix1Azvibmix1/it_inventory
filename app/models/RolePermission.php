<?php

class RolePermission
{
    private $db;
    private int $priorSchemaVersion = 0;
    private bool $freshSeed = false;
    private static bool $bootstrapped = false;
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

    /** نسخة بنية الصلاحيات الحالية — ارفعها عند أي تغيير بنيوي ليعمل الفحص مرة أخرى */
    private const SCHEMA_VERSION = '13';

    public function ensureTablesAndSeed(): void
    {
        if (self::$bootstrapped) {
            return;
        }
        self::$bootstrapped = true;

        // طريق مختصر: إذا البنية محدّثة، تخطَّ كل فحوصات DDL والتنظيف
        try {
            $this->db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'rbac_schema_version' LIMIT 1");
            $row = $this->db->single();
            $this->priorSchemaVersion = $row ? (int)($row->setting_value ?? 0) : 0;
            if ($this->priorSchemaVersion >= (int)self::SCHEMA_VERSION) {
                return;
            }
        } catch (Throwable $e) {
            // جدول الإعدادات غير موجود بعد — أكمل التهيئة الكاملة
        }

        try {
            // جدول الإعدادات أولاً: يحمل ختم النسخة وعلامات إنجاز كل خطوة
            // ترحيل على حدة، حتى لا تعيد أي إعادة تشغيل منحاً أزاله المشرف
            $this->db->query("CREATE TABLE IF NOT EXISTS `system_settings` (
                `setting_key` VARCHAR(100) PRIMARY KEY,
                `setting_value` TEXT NULL,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            // 1) إنشاء الجداول بالبنية الحديثة إن لم تكن موجودة أصلاً
            $this->db->query("CREATE TABLE IF NOT EXISTS `roles` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `slug` VARCHAR(64) NOT NULL UNIQUE,
                `name_ar` VARCHAR(120) NOT NULL,
                `description` VARCHAR(255) NULL,
                `is_system` TINYINT(1) NOT NULL DEFAULT 0,
                `scope_mode` ENUM('all','locations','own') NOT NULL DEFAULT 'all',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `permissions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `perm_key` VARCHAR(100) NOT NULL UNIQUE,
                `module` VARCHAR(64) NOT NULL DEFAULT '',
                `action_key` VARCHAR(64) NOT NULL DEFAULT '',
                `label_ar` VARCHAR(150) NOT NULL DEFAULT '',
                `is_dangerous` TINYINT(1) NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `role_permissions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `role_slug` VARCHAR(64) NOT NULL,
                `perm_key` VARCHAR(100) NOT NULL,
                UNIQUE KEY `uq_role_perm` (`role_slug`, `perm_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `role_location_scopes` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `role_slug` VARCHAR(64) NOT NULL,
                `location_id` INT NOT NULL,
                UNIQUE KEY `uq_role_loc` (`role_slug`, `location_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `user_permissions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `perm_key` VARCHAR(100) NOT NULL,
                `effect` ENUM('allow','deny') NOT NULL DEFAULT 'allow',
                `expires_at` DATETIME NULL,
                `reason` VARCHAR(255) NULL,
                `granted_by` INT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_user_perm` (`user_id`, `perm_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            // أعمدة permissions الحديثة قد تنقص بجدول قديم: أضفها قبل أي زراعة
            try {
                $this->db->query("SHOW COLUMNS FROM `permissions`");
                $permColsNow = array_map(fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''), $this->db->resultSet() ?: []);
                foreach (['action_key' => "VARCHAR(64) NOT NULL DEFAULT ''", 'is_dangerous' => "TINYINT(1) NOT NULL DEFAULT 0"] as $col => $def) {
                    if (!in_array($col, $permColsNow, true)) {
                        $this->db->query("ALTER TABLE `permissions` ADD COLUMN `{$col}` {$def}");
                        $this->db->execute();
                    }
                }
            } catch (Throwable $e) {}

            // 2) ترحيل آمن من البنية القديمة إلى البنية الحديثة (يعمل فقط عند اكتشاف الأعمدة القديمة)
            $this->migrateLegacySchemaIfNeeded();

            // 3) زراعة الأدوار الافتراضية السبعة إذا كان جدول roles فارغاً.
            //    التثبيت الجديد فعلاً = لا أدوار ولا منح سابقة؛ غير ذلك قد
            //    تكون المنح مفرّغة يدوياً فلا نعيد زراعتها فوق قرار المشرف
            $this->db->query("SELECT COUNT(*) AS cnt FROM `roles`");
            $rolesCount = (int)($this->db->single()->cnt ?? 0);
            $this->db->query("SELECT COUNT(*) AS cnt FROM `role_permissions`");
            $rpCountBefore = (int)($this->db->single()->cnt ?? 0);
            $this->freshSeed = ($rolesCount === 0 && $rpCountBefore === 0);
            if ($rolesCount === 0) {
                $this->seedDefaults();
            }

            // 4) تنظيف مفاتيح قديمة خارج الكتالوج فقط — دون إعادة زراعة
            //    الأدوار الجاهزة حتى لا تُطمس أي تخصيصات يدوية
            $this->cleanupLegacyPermissionKeys();
            $this->db->query("SELECT COUNT(*) AS cnt FROM `role_permissions`");
            $rpCount = (int)($this->db->single()->cnt ?? 0);
            if ($rpCount === 0 && $this->freshSeed) {
                $this->seedDefaultRolePermissions();
            }

            // 5) وحدة المعامل: زراعة مفاتيحها ومنح الافتراضي للأدوار الجاهزة دون مساس بالتخصيص
            $labsOk = $this->ensureLabsPermissions();

            // 6) مفاتيح v4 (أنواع الأجهزة/سجل الإجراءات/طلبات التسجيل/النسخ
            //    الاحتياطي) وv5 (إنشاء التقارير الرسمية): مزامنة تسميات
            //    الكتالوج ووراثة المنح من المفتاح الذي كان يحكم الميزة
            //    فعلياً، دون مساس بالتخصيص
            $catalogOk = $this->ensureCatalogPermissions();

            // 7) v6: إنشاء التقارير الرسمية لا يليق بأدوار الاطلاع/الجرد/
            //    المخزن/الموظف؛ يبقى للمشرف والمدير والفني (مع عرض التقارير)
            $officialOk = $this->ensureOfficialReportsPermissionV6();

            // 8) v7: سجل الإجراءات ليس من صلاحيات الفني الافتراضية؛ قد
            //    يكون وصله بوراثة reports.view عند إعادة تشغيل ترحيل سابق
            $actionsOk = $this->ensureTechnicianNoActionsLogV7();

            // 9) v9: دورا مسؤول المعامل ومسؤول القاعات الجاهزان
            $managerRolesOk = $this->ensureManagerRolesV9();

            // 10) v10: دور المحاضر/الدكتور الجاهز (نطاق شخصي own)
            $lecturerRoleOk = $this->ensureLecturerRoleV10();

            // 11) v11: وحدة المستودعات والمكاتب ودور مسؤولها الجاهز
            $warehousesOfficesOk = $this->ensureWarehousesOfficesV11();

            // 12) v12: صلاحيات صريحة للتحديثات الجديدة دون تكرار مفاتيح قائمة
            $newFeaturesOk = $this->ensureNewFeaturePermissionsV12();

            // 13) v13: تضييق منح v12 الواسع لاعتمادات الإغلاق وطلب
            //     الاستخدام وتعليقات التقييم على الأدوار المقصودة بس
            $narrowOk = $this->ensureNarrowApprovalPermissionsV13();

            // الختم عند نجاح الترحيل كاملاً فقط: لو فشل جزء منه لا نكتب
            // الختم، فيُعاد الفحص بالطلب التالي بدل بقاء وراثة ناقصة للأبد
            if (!$labsOk || !$catalogOk || !$officialOk || !$actionsOk || !$managerRolesOk || !$lecturerRoleOk || !$warehousesOfficesOk || !$newFeaturesOk || !$narrowOk) {
                error_log('[RolePermission] schema migration incomplete; stamp not written, will retry');
                return;
            }

            // ختم نسخة البنية حتى لا يتكرر الفحص مع كل طلب
            try {
                $this->db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES ('rbac_schema_version', :v)
                                  ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
                $this->db->bind(':v', self::SCHEMA_VERSION);
                $this->db->execute();
            } catch (Throwable $e) {}
        } catch (Throwable $e) {
            error_log('[RolePermission::ensureTablesAndSeed] ' . $e->getMessage());
        }
    }

    /**
     * ترحيل آمن للبنية القديمة (users.role ENUM + role_permissions + permissions + user_permissions)
     */
    private function migrateLegacySchemaIfNeeded(): void
    {
        $execSafe = function (string $sql): void {
            try {
                $this->db->query($sql);
                $this->db->execute();
            } catch (Throwable $e) {
                error_log('[RolePermission Migration] ' . $e->getMessage() . ' | SQL: ' . $sql);
            }
        };

        $getCols = function (string $table): array {
            if (!in_array($table, ['users', 'permissions', 'role_permissions', 'user_permissions'], true)) {
                return [];
            }
            try {
                $this->db->query("SHOW COLUMNS FROM `{$table}`");
                $rows = $this->db->resultSet() ?: [];
                $map  = [];
                foreach ($rows as $r) {
                    $f = is_object($r) ? ($r->Field ?? '') : ($r['Field'] ?? '');
                    if ($f !== '') {
                        $map[$f] = $r;
                    }
                }
                return $map;
            } catch (Throwable $e) {
                return [];
            }
        };

        $hasFk = function (string $table, string $fkName): bool {
            try {
                $this->db->query("SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t
                                    AND CONSTRAINT_NAME = :fk AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
                $this->db->bind(':t', $table);
                $this->db->bind(':fk', $fkName);
                return ((int)($this->db->single()->cnt ?? 0)) > 0;
            } catch (Throwable $e) {
                return false;
            }
        };

        $hasIndex = function (string $table, string $idxName): bool {
            try {
                $this->db->query("SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.STATISTICS
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :idx");
                $this->db->bind(':t', $table);
                $this->db->bind(':idx', $idxName);
                return ((int)($this->db->single()->cnt ?? 0)) > 0;
            } catch (Throwable $e) {
                return false;
            }
        };

        // 1) ترحيل users.role من ENUM إلى VARCHAR(60)
        $userCols = $getCols('users');
        if (isset($userCols['role'])) {
            $typeStr = strtolower((string)(is_object($userCols['role']) ? ($userCols['role']->Type ?? '') : ($userCols['role']['Type'] ?? '')));
            if (str_starts_with($typeStr, 'enum')) {
                $execSafe("ALTER TABLE `users` MODIFY COLUMN `role` VARCHAR(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'user'");
            }
        }

        // 2) ترحيل permissions (إزالة العمود القديم code وضمان perm_key)
        $permCols = $getCols('permissions');
        if (isset($permCols['code'])) {
            if (!isset($permCols['perm_key'])) {
                $execSafe("ALTER TABLE `permissions` ADD COLUMN `perm_key` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER `id`");
            }
            $execSafe("UPDATE `permissions` SET `perm_key` = `code` WHERE (`perm_key` IS NULL OR `perm_key` = '') AND `code` IS NOT NULL");

            // إسقاط أي فهرس فريد قديم على code
            try {
                $this->db->query("SELECT DISTINCT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions'
                                    AND COLUMN_NAME = 'code' AND INDEX_NAME <> 'PRIMARY'");
                foreach ($this->db->resultSet() ?: [] as $idxRow) {
                    $idxName = (string)(is_object($idxRow) ? $idxRow->INDEX_NAME : ($idxRow['INDEX_NAME'] ?? ''));
                    if ($idxName !== '') {
                        // اسم فهرس من قاعدة البيانات (second-order): تهريب backtick قبل DDL
                        $quotedIdx = '`' . str_replace('`', '``', $idxName) . '`';
                        $execSafe("ALTER TABLE `permissions` DROP INDEX {$quotedIdx}");
                    }
                }
            } catch (Throwable $e) {}

            $execSafe("ALTER TABLE `permissions` DROP COLUMN `code`");
            $execSafe("ALTER TABLE `permissions` MODIFY COLUMN `perm_key` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL");
            if (!$hasIndex('permissions', 'uq_permissions_perm_key')) {
                $execSafe("ALTER TABLE `permissions` ADD UNIQUE KEY `uq_permissions_perm_key` (`perm_key`)");
            }
        }

        // 3) ترحيل role_permissions (إزالة fk_rp_perm + role + permission_code وإضافة id + uq_role_perm)
        $rpCols = $getCols('role_permissions');
        if (isset($rpCols['role']) || isset($rpCols['permission_code']) || !isset($rpCols['id'])) {
            if ($hasFk('role_permissions', 'fk_rp_perm')) {
                $execSafe("ALTER TABLE `role_permissions` DROP FOREIGN KEY `fk_rp_perm`");
            }
            if (!isset($rpCols['role_slug'])) {
                $execSafe("ALTER TABLE `role_permissions` ADD COLUMN `role_slug` VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            }
            if (!isset($rpCols['perm_key'])) {
                $execSafe("ALTER TABLE `role_permissions` ADD COLUMN `perm_key` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            }
            if (isset($rpCols['role']) && isset($rpCols['permission_code'])) {
                $execSafe("UPDATE `role_permissions`
                           SET `role_slug` = IF(LOWER(REPLACE(`role`,'_','')) = 'superadmin', 'superadmin', `role`),
                               `perm_key`  = `permission_code`
                           WHERE (`role_slug` IS NULL OR `role_slug` = '') AND `role` IS NOT NULL");
            }
            if (!isset($rpCols['id'])) {
                $execSafe("ALTER TABLE `role_permissions` DROP PRIMARY KEY");
            }
            if (isset($rpCols['role'])) {
                $execSafe("ALTER TABLE `role_permissions` DROP COLUMN `role`");
            }
            if (isset($rpCols['permission_code'])) {
                $execSafe("ALTER TABLE `role_permissions` DROP COLUMN `permission_code`");
            }
            if (!isset($rpCols['id'])) {
                $execSafe("ALTER TABLE `role_permissions` ADD COLUMN `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST");
            }
            $execSafe("DELETE FROM `role_permissions` WHERE `role_slug` IS NULL OR `role_slug` = '' OR `perm_key` IS NULL OR `perm_key` = ''");
            $execSafe("ALTER TABLE `role_permissions`
                       MODIFY COLUMN `role_slug` VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
                       MODIFY COLUMN `perm_key`  VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL");
            if (!$hasIndex('role_permissions', 'uq_role_perm')) {
                $execSafe("ALTER TABLE `role_permissions` ADD UNIQUE KEY `uq_role_perm` (`role_slug`, `perm_key`)");
            }
        }

        // 4) ترحيل user_permissions (إزالة fk_up_perm + permission_code + allowed وإضافة id + granted_by + created_at)
        $upCols = $getCols('user_permissions');
        if (isset($upCols['permission_code']) || isset($upCols['allowed']) || !isset($upCols['id'])) {
            if ($hasFk('user_permissions', 'fk_up_perm')) {
                $execSafe("ALTER TABLE `user_permissions` DROP FOREIGN KEY `fk_up_perm`");
            }
            if (!isset($upCols['perm_key'])) {
                $execSafe("ALTER TABLE `user_permissions` ADD COLUMN `perm_key` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            }
            if (!isset($upCols['effect'])) {
                $execSafe("ALTER TABLE `user_permissions` ADD COLUMN `effect` ENUM('allow','deny') NOT NULL DEFAULT 'allow'");
            }
            if (isset($upCols['permission_code'])) {
                $execSafe("UPDATE `user_permissions` SET `perm_key` = `permission_code` WHERE (`perm_key` IS NULL OR `perm_key` = '') AND `permission_code` IS NOT NULL");
            }
            if (isset($upCols['allowed'])) {
                $execSafe("UPDATE `user_permissions` SET `effect` = IF(`allowed` = 0, 'deny', 'allow')");
            }
            if (!isset($upCols['id'])) {
                $execSafe("ALTER TABLE `user_permissions` DROP PRIMARY KEY");
            }
            if (isset($upCols['permission_code'])) {
                $execSafe("ALTER TABLE `user_permissions` DROP COLUMN `permission_code`");
            }
            if (isset($upCols['allowed'])) {
                $execSafe("ALTER TABLE `user_permissions` DROP COLUMN `allowed`");
            }
            if (!isset($upCols['id'])) {
                $execSafe("ALTER TABLE `user_permissions` ADD COLUMN `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST");
            }
            if (!isset($upCols['expires_at'])) {
                $execSafe("ALTER TABLE `user_permissions` ADD COLUMN `expires_at` DATETIME NULL");
            }
            if (!isset($upCols['reason'])) {
                $execSafe("ALTER TABLE `user_permissions` ADD COLUMN `reason` VARCHAR(255) NULL");
            }
            if (!isset($upCols['granted_by'])) {
                $execSafe("ALTER TABLE `user_permissions` ADD COLUMN `granted_by` INT NULL");
            }
            if (!isset($upCols['created_at'])) {
                $execSafe("ALTER TABLE `user_permissions` ADD COLUMN `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
            }
            $execSafe("DELETE FROM `user_permissions` WHERE `perm_key` IS NULL OR `perm_key` = ''");
            $execSafe("ALTER TABLE `user_permissions` MODIFY COLUMN `perm_key` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL");
            if (!$hasIndex('user_permissions', 'uq_user_perm')) {
                $execSafe("ALTER TABLE `user_permissions` ADD UNIQUE KEY `uq_user_perm` (`user_id`, `perm_key`)");
            }
        }
    }

    /**
     * حذف صفوف role_permissions ذات مفاتيح قديمة خارج الكتالوج الحالي.
     * يرجع true إذا وُجدت مفاتيح قديمة وحُذفت (دون أي إعادة زراعة).
     */
    private function cleanupLegacyPermissionKeys(): bool
    {
        try {
            $this->db->query("SELECT DISTINCT perm_key FROM `role_permissions`");
            $rows = $this->db->resultSet() ?: [];
            $valid = self::allPermissionKeys();
            $legacy = [];
            foreach ($rows as $r) {
                $k = (string)(is_object($r) ? ($r->perm_key ?? '') : ($r['perm_key'] ?? ''));
                if ($k !== '' && !in_array($k, $valid, true)) {
                    $legacy[] = $k;
                }
            }
            if (!$legacy) {
                return false;
            }
            $placeholders = [];
            foreach ($legacy as $i => $k) {
                $placeholders[] = ':lk' . $i;
            }
            $this->db->query("DELETE FROM `role_permissions` WHERE perm_key IN (" . implode(',', $placeholders) . ")");
            foreach ($legacy as $i => $k) {
                $this->db->bind(':lk' . $i, $k);
            }
            $this->db->execute();
            self::$permCache = [];
            return true;
        } catch (Throwable $e) {
            error_log('[RolePermission cleanupLegacy] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * علامة إنجاز خطوة ترحيل واحدة في system_settings. وجودها يعني أن
     * الخطوة نُفذت بنجاح من قبل، فلا تُعاد أبداً مهما فشل ختم النسخة أو
     * رُفعت نسخة البنية لاحقاً — وإلا عاد منحٌ أزاله المشرف يدوياً.
     */
    private function migrationDone(string $name): bool
    {
        try {
            $this->db->query("SELECT setting_value FROM system_settings WHERE setting_key = :k LIMIT 1");
            $this->db->bind(':k', 'rbac_migration_' . $name);
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function markMigrationDone(string $name): bool
    {
        try {
            $this->db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:k, '1')
                              ON DUPLICATE KEY UPDATE setting_value = '1'");
            $this->db->bind(':k', 'rbac_migration_' . $name);
            $this->db->execute();
            return true;
        } catch (Throwable $e) {
            error_log('[RolePermission markMigrationDone] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * وحدة المعامل (أُضيفت لاحقاً): زراعة مفاتيحها في كتالوج الصلاحيات
     * ومنح الافتراضي للأدوار الجاهزة فقط إن لم يكن للدور أي صلاحية معامل
     * مسبقاً، حتى لا نطمس تخصيصاً يدوياً سابقاً.
     */
    private function ensureLabsPermissions(): bool
    {
        try {
            $labels = ['view' => 'عرض', 'create' => 'إضافة واستيراد', 'edit' => 'تعديل', 'delete' => 'حذف'];
            // أعمدة permissions قد تختلف بين النسخ: اكتشف الموجود منها
            $this->db->query("SHOW COLUMNS FROM `permissions`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''), $this->db->resultSet() ?: []);
            foreach ($labels as $act => $lbl) {
                $fields = ['perm_key' => 'labs.' . $act, 'module' => 'labs', 'label_ar' => $lbl];
                if (in_array('action_key', $cols, true)) $fields['action_key'] = $act;
                if (in_array('is_dangerous', $cols, true)) $fields['is_dangerous'] = $act === 'delete' ? 1 : 0;
                $names = implode(', ', array_keys($fields));
                $vals  = ':' . implode(', :', array_keys($fields));
                $this->db->query("INSERT IGNORE INTO `permissions` ({$names}) VALUES ({$vals})");
                foreach ($fields as $k => $v) $this->db->bind(':' . $k, $v);
                $this->db->execute();
            }
            // المنح مرة واحدة فقط: علامة الإنجاز، أو نسخة سابقة وصلت v3
            // (المعامل دخلت عندها)، أو تثبيت جديد زرع الافتراضي أصلاً
            if ($this->migrationDone('labs_grants') || $this->priorSchemaVersion >= 3 || $this->freshSeed) {
                return $this->markMigrationDone('labs_grants');
            }
            $grants = [
                'manager'       => ['labs.view', 'labs.create', 'labs.edit', 'labs.delete'],
                'technician'    => ['labs.view', 'labs.edit'],
                'storekeeper'   => ['labs.view'],
                'stock_auditor' => ['labs.view'],
                'auditor'       => ['labs.view'],
            ];
            foreach ($grants as $slug => $keys) {
                $this->db->query("SELECT COUNT(*) AS cnt FROM role_permissions
                                  WHERE role_slug = :slug AND perm_key LIKE 'labs.%'");
                $this->db->bind(':slug', $slug);
                if ((int)($this->db->single()->cnt ?? 0) > 0) {
                    continue; // للدور تخصيص سابق: لا نلمسه
                }
                foreach ($keys as $pk) {
                    $this->db->query("INSERT IGNORE INTO role_permissions (role_slug, perm_key) VALUES (:slug, :pk)");
                    $this->db->bind(':slug', $slug);
                    $this->db->bind(':pk', $pk);
                    $this->db->execute();
                }
            }
            self::$permCache = [];
            return $this->markMigrationDone('labs_grants');
        } catch (Throwable $e) {
            error_log('[RolePermission ensureLabsPermissions] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * مزامنة كتالوج الصلاحيات مع قاعدة البيانات + وراثة مفاتيح v4/v5:
     * - upsert تسميات كل مفاتيح الكتالوج في جدول permissions (عمود-واعٍ)
     * - كل مفتاح جديد يرث منح الدور والاستثناءات الفردية من المفتاح الذي
     *   كان يحكم الميزة فعلياً، فيبقى وصول كل دور (جاهز أو مخصص) كما هو
     */
    private function ensureCatalogPermissions(): bool
    {
        try {
            $this->db->query("SHOW COLUMNS FROM `permissions`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''), $this->db->resultSet() ?: []);
            foreach (['action_key' => "VARCHAR(64) NOT NULL DEFAULT ''", 'is_dangerous' => "TINYINT(1) NOT NULL DEFAULT 0"] as $col => $def) {
                if (!in_array($col, $cols, true)) {
                    try {
                        $this->db->query("ALTER TABLE `permissions` ADD COLUMN `{$col}` {$def}");
                        $this->db->execute();
                        $cols[] = $col;
                    } catch (Throwable $e) {}
                }
            }

            // وراثة المنح مرة واحدة لكل مفتاح، وقبل إدخاله الكتالوج:
            // مفتاح جديد ← المفتاح الذي كان يحكم الميزة فعلياً.
            // لا وراثة إن وُجدت علامة إنجاز المفتاح، أو كان المفتاح موجوداً
            // أصلاً بجدول permissions (ورث بتشغيل سابق حتى لو فشل الختم)،
            // أو وصلت النسخة السابقة لنسخة إدخاله، أو هذا تثبيت جديد زرع
            // الافتراضي. بهذا لا تعيد إعادة التشغيل منحاً أزاله المشرف،
            // ولا يرث الفني reports.actions من reports.view التي أخذها بـv6.
            $inherit = [
                // المفتاح الجديد => [المفتاح القديم, نسخة الإدخال]
                'device_types.view'   => ['assets.view', 4],
                'device_types.create' => ['assets.create', 4],
                'device_types.edit'   => ['assets.edit', 4],
                'device_types.delete' => ['assets.delete', 4],
                'reports.actions'     => ['reports.view', 4],
                'reports.create'      => ['reports.export', 5],
                'users.requests'      => ['users.edit', 4],
                'settings.backup'     => ['settings.edit', 4],
                // v8: القاعات الدراسية ترث منح المعامل (نفس الإدارة)
                'classrooms.view'     => ['labs.view', 8],
                'classrooms.create'   => ['labs.create', 8],
                'classrooms.edit'     => ['labs.edit', 8],
                'classrooms.delete'   => ['labs.delete', 8],
                // v12: كل مفتاح جديد يرث من المفتاح الذي كان يحكم
                // الميزة فعلياً، فلا يفقد أي دور وصوله الحالي، ويقدر
                // المشرف سحبه وحده بعدها من المصفوفة دون تكرار صلاحية
                'dashboard.my_day'    => ['tickets.view', 12],
                'dashboard.team'      => ['tickets.view', 12],
                'assets.scan'         => ['assets.view', 12],
                'reports.weekly'      => ['reports.view', 12],
                'ratings.view'        => ['reports.view', 12],
                'ratings.comments'    => ['reports.view', 12],
                'tickets.templates'   => ['settings.edit', 12],
            ];
            $this->db->query("SELECT perm_key FROM `permissions`");
            $existingKeys = array_map(
                fn($r) => (string)(is_object($r) ? ($r->perm_key ?? '') : ($r['perm_key'] ?? '')),
                $this->db->resultSet() ?: []
            );
            $inheritOk = true;
            $failedKeys = [];
            foreach ($inherit as $newKey => [$oldKey, $introducedIn]) {
                $marker = 'inherit_' . str_replace('.', '_', $newKey);
                if ($this->migrationDone($marker)
                    || in_array($newKey, $existingKeys, true)
                    || $this->priorSchemaVersion >= $introducedIn
                    || $this->freshSeed) {
                    if (!$this->markMigrationDone($marker)) {
                        $inheritOk = false;
                    }
                    continue;
                }
                try {
                    $this->db->query("INSERT IGNORE INTO role_permissions (role_slug, perm_key)
                                      SELECT role_slug, :new_key FROM role_permissions WHERE perm_key = :old_key");
                    $this->db->bind(':new_key', $newKey);
                    $this->db->bind(':old_key', $oldKey);
                    $this->db->execute();

                    // الاستثناءات الفردية أيضاً، حتى لا يتسرب منح/سحب قديم
                    $this->db->query("INSERT IGNORE INTO user_permissions
                                        (user_id, perm_key, effect, expires_at, reason, granted_by)
                                      SELECT user_id, :new_key, effect, expires_at, reason, granted_by
                                      FROM user_permissions WHERE perm_key = :old_key");
                    $this->db->bind(':new_key', $newKey);
                    $this->db->bind(':old_key', $oldKey);
                    $this->db->execute();

                    if (!$this->markMigrationDone($marker)) {
                        $inheritOk = false;
                        $failedKeys[] = $newKey;
                    }
                } catch (Throwable $e) {
                    // فشل جزئي بالوراثة: لا علامة ولا ختم، والمفتاح لا
                    // يدخل الكتالوج حتى تنجح المحاولة التالية كاملة
                    $inheritOk = false;
                    $failedKeys[] = $newKey;
                    error_log('[RolePermission ensureCatalogPermissions inherit] ' . $e->getMessage());
                }
            }

            foreach (self::modulesCatalog() as $mod => $def) {
                $dangerList = $def['danger'] ?? [];
                foreach (array_merge($def['crud'], $def['special']) as $act => $lbl) {
                    if (in_array("{$mod}.{$act}", $failedKeys, true)) {
                        continue;
                    }
                    $fields = ['perm_key' => "{$mod}.{$act}", 'module' => $mod, 'label_ar' => $lbl];
                    if (in_array('action_key', $cols, true)) $fields['action_key'] = $act;
                    if (in_array('is_dangerous', $cols, true)) $fields['is_dangerous'] = in_array($act, $dangerList, true) ? 1 : 0;
                    $names = implode(', ', array_keys($fields));
                    $vals  = ':' . implode(', :', array_keys($fields));
                    $updates = implode(', ', array_map(
                        fn($k) => "{$k} = VALUES({$k})",
                        array_values(array_diff(array_keys($fields), ['perm_key']))
                    ));
                    $this->db->query("INSERT INTO `permissions` ({$names}) VALUES ({$vals})
                                      ON DUPLICATE KEY UPDATE {$updates}");
                    foreach ($fields as $k => $v) $this->db->bind(':' . $k, $v);
                    $this->db->execute();
                }
            }

            self::$permCache = [];
            return $inheritOk;
        } catch (Throwable $e) {
            error_log('[RolePermission ensureCatalogPermissions] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * ترحيل v6 لصلاحية التقارير الرسمية:
     * وراثة v5 من reports.export منحت reports.create لأدوار اطلاع/جرد،
     * وهي صلاحية إنشاء وتعديل وحذف خطابات رسمية. نزيلها من الأدوار
     * الجاهزة غير المخولة، ونمنح الفني العرض والإنشاء. الأدوار المخصصة
     * والاستثناءات الفردية لا تُمس لأنها منح صريحة من الإدارة.
     */
    private function ensureOfficialReportsPermissionV6(): bool
    {
        try {
            // مرة واحدة فقط: إعادة التشغيل كانت ستحذف منحاً يدوياً لاحقاً
            // للمدقق، وتعيد منح الفني ما أزاله المشرف
            if ($this->migrationDone('official_reports_v6') || $this->priorSchemaVersion >= 6 || $this->freshSeed) {
                return $this->markMigrationDone('official_reports_v6');
            }
            $this->db->query("DELETE FROM role_permissions
                              WHERE perm_key = 'reports.create'
                                AND role_slug IN ('auditor', 'stock_auditor', 'storekeeper', 'user')");
            $this->db->execute();

            foreach (['reports.view', 'reports.create'] as $permKey) {
                $this->db->query("INSERT IGNORE INTO role_permissions (role_slug, perm_key)
                                  VALUES ('technician', :perm_key)");
                $this->db->bind(':perm_key', $permKey);
                $this->db->execute();
            }
            self::$permCache = [];
            return $this->markMigrationDone('official_reports_v6');
        } catch (Throwable $e) {
            error_log('[RolePermission ensureOfficialReportsPermissionV6] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * ترحيل v7: إزالة reports.actions من الفني مرة واحدة. ليست بافتراضي
     * الفني، لكن إعادة تشغيل وراثة v4 بعد منح الفني reports.view بـv6
     * كانت تمنحها له. العلامة تمنع تكرار الحذف لو منحها المشرف لاحقاً
     * عن قصد. الاستثناءات الفردية لا تُمس.
     */
    private function ensureTechnicianNoActionsLogV7(): bool
    {
        try {
            if ($this->migrationDone('technician_no_actions_v7') || $this->freshSeed) {
                return $this->markMigrationDone('technician_no_actions_v7');
            }
            $this->db->query("DELETE FROM role_permissions
                              WHERE perm_key = 'reports.actions' AND role_slug = 'technician'");
            $this->db->execute();
            self::$permCache = [];
            return $this->markMigrationDone('technician_no_actions_v7');
        } catch (Throwable $e) {
            error_log('[RolePermission ensureTechnicianNoActionsLogV7] ' . $e->getMessage());
            return false;
        }
    }


    /**
     * ترحيل v9: دورا مسؤول المعامل ومسؤول القاعات الجاهزان.
     * يُنشأ الدور إن لم يوجد ويأخذ صلاحياته الافتراضية مرة واحدة بعلامة
     * إنجاز؛ دور موجود مسبقاً بتخصيص يدوي (is_system=0) لا تُمس صلاحياته،
     * ودور نظامي من محاولة سابقة ناقصة تُستكمل منحته بـ INSERT IGNORE
     * دون حذف أي تخصيص. بعد العلامة لا تُعاد المنح أبداً.
     */
    private function ensureManagerRolesV9(): bool
    {
        try {
            if ($this->migrationDone('manager_roles_v9') || $this->priorSchemaVersion >= 9) {
                return $this->markMigrationDone('manager_roles_v9');
            }
            $presets = [
                ['labs_manager', 'مسؤول معامل', 'إدارة المعامل وأنواع الأجهزة وجولاتها وبلاغاتها وتقاريرها'],
                ['classrooms_manager', 'مسؤول قاعات', 'إدارة القاعات الدراسية وجولاتها وبلاغات الباركود وتقاريرها'],
            ];
            foreach ($presets as [$slug, $name, $desc]) {
                $existing = $this->getRoleBySlug($slug);
                if (!$existing) {
                    $this->db->query("INSERT IGNORE INTO `roles` (slug, name_ar, description, scope_mode, is_system)
                                      VALUES (:slug, :name, :desc, 'all', 1)");
                    $this->db->bind(':slug', $slug);
                    $this->db->bind(':name', $name);
                    $this->db->bind(':desc', $desc);
                    $this->db->execute();
                    $existing = $this->getRoleBySlug($slug);
                }
                // دور مخصص سابق بنفس المعرّف: تخصيصه يبقى كما هو
                if ($existing && (int)($existing->is_system ?? 0) !== 1) {
                    continue;
                }
                foreach (self::defaultPermissionsFor($slug) ?? [] as $pk) {
                    $this->db->query("INSERT IGNORE INTO role_permissions (role_slug, perm_key) VALUES (:slug, :pk)");
                    $this->db->bind(':slug', $slug);
                    $this->db->bind(':pk', $pk);
                    $this->db->execute();
                }
            }
            self::$permCache = [];
            return $this->markMigrationDone('manager_roles_v9');
        } catch (Throwable $e) {
            error_log('[RolePermission ensureManagerRolesV9] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * ترحيل v10: دور المحاضر/الدكتور الجاهز بنطاق شخصي (own).
     * نفس قاعدة v9: يُنشأ إن لم يوجد ويأخذ افتراضيه مرة واحدة بعلامة؛
     * دور مخصص سابق بنفس المعرّف لا تُمس صلاحياته ولا نطاقه.
     */
    private function ensureLecturerRoleV10(): bool
    {
        try {
            if ($this->migrationDone('lecturer_role_v10') || $this->priorSchemaVersion >= 10) {
                return $this->markMigrationDone('lecturer_role_v10');
            }
            $existing = $this->getRoleBySlug('lecturer');
            if (!$existing) {
                $this->db->query("INSERT IGNORE INTO `roles` (slug, name_ar, description, scope_mode, is_system)
                                  VALUES ('lecturer', 'محاضر / دكتور', 'يرفع بلاغاته ويتابعها ويطلب استخدام المعامل والقاعات لنفسه فقط', 'own', 1)");
                $this->db->execute();
                $existing = $this->getRoleBySlug('lecturer');
            }
            if ($existing && (int)($existing->is_system ?? 0) === 1) {
                foreach (self::defaultPermissionsFor('lecturer') ?? [] as $pk) {
                    $this->db->query("INSERT IGNORE INTO role_permissions (role_slug, perm_key) VALUES ('lecturer', :pk)");
                    $this->db->bind(':pk', $pk);
                    $this->db->execute();
                }
            }
            self::$permCache = [];
            return $this->markMigrationDone('lecturer_role_v10');
        } catch (Throwable $e) {
            error_log('[RolePermission ensureLecturerRoleV10] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * ترحيل v11: وحدة المستودعات والمكاتب (warehouses_offices) ودور
     * «مسؤول مستودعات ومكاتب» الجاهز. المنح صريحة مرة واحدة بعلامة
     * إنجاز وINSERT IGNORE، مو وراثة من القاعات: مسؤول القاعات
     * والمعامل والمحاضر والموظف ما يأخذون شيئاً منها. المدير الأربع
     * كلها، الفني عرض وتعديل، وأمين المخزن ومسؤول الجرد والمدقق عرض.
     * دور مخصص سابق بنفس معرّف المسؤول لا تُمس صلاحياته.
     */
    private function ensureWarehousesOfficesV11(): bool
    {
        try {
            if ($this->migrationDone('warehouses_offices_v11') || $this->priorSchemaVersion >= 11) {
                return $this->markMigrationDone('warehouses_offices_v11');
            }
            $existing = $this->getRoleBySlug('warehouses_offices_manager');
            if (!$existing) {
                $this->db->query("INSERT IGNORE INTO `roles` (slug, name_ar, description, scope_mode, is_system)
                                  VALUES ('warehouses_offices_manager', 'مسؤول مستودعات ومكاتب',
                                          'إدارة المستودعات والمكاتب وتجهيزاتها وبلاغاتها وتقاريرها', 'all', 1)");
                $this->db->execute();
                $existing = $this->getRoleBySlug('warehouses_offices_manager');
            }
            $grants = [
                'manager'       => ['warehouses_offices.view', 'warehouses_offices.create',
                                    'warehouses_offices.edit', 'warehouses_offices.delete'],
                'technician'    => ['warehouses_offices.view', 'warehouses_offices.edit'],
                'storekeeper'   => ['warehouses_offices.view'],
                'stock_auditor' => ['warehouses_offices.view'],
                'auditor'       => ['warehouses_offices.view'],
            ];
            if ($existing && (int)($existing->is_system ?? 0) === 1) {
                $grants['warehouses_offices_manager'] =
                    self::defaultPermissionsFor('warehouses_offices_manager') ?? [];
            }
            foreach ($grants as $slug => $keys) {
                foreach ($keys as $pk) {
                    $this->db->query("INSERT IGNORE INTO role_permissions (role_slug, perm_key) VALUES (:slug, :pk)");
                    $this->db->bind(':slug', $slug);
                    $this->db->bind(':pk', $pk);
                    $this->db->execute();
                }
            }
            self::$permCache = [];
            return $this->markMigrationDone('warehouses_offices_v11');
        } catch (Throwable $e) {
            error_log('[RolePermission ensureWarehousesOfficesV11] ' . $e->getMessage());
            return false;
        }
    }


    /**
     * ترحيل v12: مفاتيح لا مفتاح قديماً واحداً يحكمها:
     * - building_readiness.view كانت بصلاحية عرض المعامل أو القاعات،
     *   فيرثها من عنده أيٌّ منهما (منح دور واستثناءات فردية).
     * - tickets.close_approve وbookings.approve كانتا بالعلاقة وحدها
     *   (مدير مباشر / مسؤول قسم)، فتُمنحان مرة واحدة لكل دور قائم
     *   عدا المحاضر حتى لا تتعطل قرارات قائمة، وتبقى العلاقة شرطاً
     *   إضافياً في الكود. الأدوار الجديدة تأخذها من الافتراضي أو
     *   الاستنساخ، والمشرف يقدر سحبها من أي دور بعدها.
     * علامة إنجاز واحدة تمنع إعادة المنح بعد سحب يدوي.
     */
    private function ensureNewFeaturePermissionsV12(): bool
    {
        try {
            if ($this->migrationDone('new_feature_permissions_v12')
                || $this->priorSchemaVersion >= 12 || $this->freshSeed) {
                return $this->markMigrationDone('new_feature_permissions_v12');
            }
            // خريطة الجاهزية: وراثة من عرض المعامل أو القاعات
            $this->db->query("INSERT IGNORE INTO role_permissions (role_slug, perm_key)
                              SELECT DISTINCT role_slug, 'building_readiness.view'
                              FROM role_permissions
                              WHERE perm_key IN ('labs.view', 'classrooms.view')");
            $this->db->execute();
            $this->db->query("INSERT IGNORE INTO user_permissions
                                (user_id, perm_key, effect, expires_at, reason, granted_by)
                              SELECT user_id, 'building_readiness.view', effect,
                                     expires_at, reason, granted_by
                              FROM user_permissions
                              WHERE perm_key IN ('labs.view', 'classrooms.view')
                                AND effect = 'allow'");
            $this->db->execute();
            // اعتمادا الإغلاق وطلب الاستخدام: كل دور قائم عدا المحاضر
            foreach (['tickets.close_approve', 'bookings.approve'] as $permKey) {
                $this->db->query("INSERT IGNORE INTO role_permissions (role_slug, perm_key)
                                  SELECT slug, :pk FROM roles
                                  WHERE slug <> 'lecturer'");
                $this->db->bind(':pk', $permKey);
                $this->db->execute();
            }
            self::$permCache = [];
            return $this->markMigrationDone('new_feature_permissions_v12');
        } catch (Throwable $e) {
            error_log('[RolePermission ensureNewFeaturePermissionsV12] ' . $e->getMessage());
            return false;
        }
    }


    /**
     * ترحيل v13: تضييق منح v12 الواسع مرة واحدة بعلامة إنجاز.
     * v12 منحت tickets.close_approve وbookings.approve لكل دور قائم
     * عدا المحاضر حتى لا تتعطل قرارات قائمة، ووراثة ratings.comments
     * من reports.view وصلتها لأدوار اطلاع/جرد/مخزن/موظف وفني.
     * الافتراضي المقصود أضيق: الاعتمادان للمشرف والمدير ومسؤولي
     * الأقسام والفني (مدير مباشر محتمل)، وتعليقات التقييم للمشرف
     * والمدير ومسؤولي الأقسام والمدقق. نزيل المنح الزائد من الأدوار
     * الجاهزة غير المقصودة فقط؛ الأدوار المخصصة والاستثناءات
     * الفردية منح صريحة من الإدارة فلا تُمس، وعلاقة المدير
     * المباشر/مسؤول القسم تبقى شرطاً إضافياً في الكود فوق الصلاحية.
     * العلامة تمنع تكرار الحذف لو منحها المشرف لاحقاً عن قصد.
     */
    private function ensureNarrowApprovalPermissionsV13(): bool
    {
        try {
            if ($this->migrationDone('narrow_approval_permissions_v13')
                || $this->priorSchemaVersion >= 13 || $this->freshSeed) {
                return $this->markMigrationDone('narrow_approval_permissions_v13');
            }
            $this->db->query("DELETE FROM role_permissions
                              WHERE perm_key IN ('tickets.close_approve', 'bookings.approve')
                                AND role_slug IN ('auditor', 'stock_auditor', 'storekeeper', 'user', 'lecturer')");
            $this->db->execute();
            $this->db->query("DELETE FROM role_permissions
                              WHERE perm_key = 'ratings.comments'
                                AND role_slug IN ('technician', 'stock_auditor', 'storekeeper', 'user', 'lecturer')");
            $this->db->execute();
            self::$permCache = [];
            return $this->markMigrationDone('narrow_approval_permissions_v13');
        } catch (Throwable $e) {
            error_log('[RolePermission ensureNarrowApprovalPermissionsV13] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * صلاحيات كل دور جاهز الافتراضية (null = دور مخصص ما له افتراضي).
     * المدير شبه كامل: كل الصلاحيات إلا إدارة الأدوار نفسها.
     */
    public static function defaultPermissionsFor(string $slug): ?array
    {
        $allKeys = self::allPermissionKeys();

        $defaultsMap = [
            'superadmin' => $allKeys,
            'manager' => array_values(array_filter($allKeys, fn($k) => !in_array($k, ['settings.roles'], true))),
            'labs_manager' => [
                'labs.view', 'labs.create', 'labs.edit', 'labs.delete',
                'device_types.view', 'device_types.create', 'device_types.edit',
                'assets.view', 'assets.scan',
                'tickets.view', 'tickets.create', 'tickets.edit', 'tickets.assign',
                'tickets.templates', 'tickets.close_approve',
                'reports.view', 'reports.create', 'reports.export', 'reports.weekly',
                'dashboard.my_day', 'dashboard.team', 'building_readiness.view',
                'ratings.view', 'ratings.comments', 'bookings.approve',
                'locations.view',
            ],
            'classrooms_manager' => [
                'classrooms.view', 'classrooms.create', 'classrooms.edit', 'classrooms.delete',
                'tickets.view', 'tickets.create', 'tickets.edit', 'tickets.assign',
                'tickets.templates', 'tickets.close_approve',
                'reports.view', 'reports.create', 'reports.export', 'reports.weekly',
                'dashboard.my_day', 'dashboard.team', 'building_readiness.view',
                'ratings.view', 'ratings.comments', 'bookings.approve',
                'locations.view',
            ],
            // مسؤول مستودعات ومكاتب: المستودعات والمكاتب والبلاغات والتقارير
            // ومهام اليوم ولوحة فريقي والتقييمات والاعتمادات وعرض المواقع
            'warehouses_offices_manager' => [
                'warehouses_offices.view', 'warehouses_offices.create',
                'warehouses_offices.edit', 'warehouses_offices.delete',
                'tickets.view', 'tickets.create', 'tickets.edit', 'tickets.assign',
                'tickets.templates', 'tickets.close_approve',
                'reports.view', 'reports.create', 'reports.export', 'reports.weekly',
                'dashboard.my_day', 'dashboard.team',
                'ratings.view', 'ratings.comments', 'bookings.approve',
                'locations.view',
            ],
            'technician' => [
                'assets.view', 'assets.create', 'assets.edit', 'assets.assign',
                'device_types.view', 'device_types.create', 'device_types.edit',
                'tickets.view', 'tickets.create', 'tickets.edit', 'tickets.assign',
                'spare_parts.view', 'spare_parts.adjust',
                'licenses.view', 'licenses.assign',
                'labs.view', 'labs.edit',
                'classrooms.view', 'classrooms.edit',
                'warehouses_offices.view', 'warehouses_offices.edit',
                'stocktake.view', 'stocktake.edit',
                'reports.view', 'reports.create',
                'dashboard.my_day', 'dashboard.team', 'building_readiness.view',
                'assets.scan', 'ratings.view',
                'tickets.close_approve', 'bookings.approve',
                'locations.view',
            ],
            'storekeeper' => [
                'assets.view', 'assets.create', 'assets.edit',
                'device_types.view', 'device_types.create', 'device_types.edit',
                'spare_parts.view', 'spare_parts.create', 'spare_parts.edit', 'spare_parts.adjust',
                'stocktake.view', 'stocktake.create', 'stocktake.edit',
                'labs.view', 'classrooms.view', 'warehouses_offices.view',
                'dashboard.my_day', 'assets.scan',
                'locations.view',
            ],
            'stock_auditor' => [
                'assets.view', 'device_types.view',
                'spare_parts.view',
                'stocktake.view', 'stocktake.create', 'stocktake.edit', 'stocktake.complete', 'labs.view', 'classrooms.view', 'warehouses_offices.view',
                'reports.view', 'reports.export', 'reports.actions', 'reports.weekly',
                'dashboard.my_day', 'building_readiness.view', 'assets.scan',
                'locations.view',
            ],
            'auditor' => [
                'assets.view', 'device_types.view', 'tickets.view', 'spare_parts.view', 'licenses.view', 'labs.view', 'classrooms.view', 'warehouses_offices.view',
                'stocktake.view', 'reports.view', 'reports.export', 'reports.actions', 'reports.weekly',
                'dashboard.my_day', 'building_readiness.view', 'assets.scan',
                'ratings.view', 'ratings.comments',
                'locations.view', 'users.view',
            ],
            'user' => [
                'assets.view', 'assets.scan', 'device_types.view',
                'tickets.view', 'tickets.create',
                'dashboard.my_day',
            ],
            // محاضر/دكتور: بلاغاته وحجوزاته بس (نطاق own)،
            // وعرض المعامل والقاعات عشان يبلّغ ويحجز
            'lecturer' => [
                'tickets.view', 'tickets.create',
                'labs.view', 'classrooms.view',
                'dashboard.my_day', 'building_readiness.view',
            ],
        ];

        return $defaultsMap[self::normalizeRoleSlug($slug)] ?? null;
    }

    public function seedDefaultRolePermissions(): void
    {
        foreach (['superadmin', 'manager', 'labs_manager', 'classrooms_manager', 'warehouses_offices_manager', 'technician', 'storekeeper', 'stock_auditor', 'auditor', 'user', 'lecturer'] as $slug) {
            $permList = self::defaultPermissionsFor($slug);
            if ($permList !== null) {
                $this->replaceRolePermissions($slug, $permList);
            }
        }
    }

    /** استعادة صلاحيات دور جاهز لافتراضيها. false = دور مخصص بلا افتراضي */
    public function restoreRoleDefaults(string $slug): bool
    {
        $permList = self::defaultPermissionsFor($slug);
        if ($permList === null) {
            return false;
        }
        $this->replaceRolePermissions(self::normalizeRoleSlug($slug), $permList);
        return true;
    }
    /**
     * تعريف وحدات النظام وصلاحياتها القياسية والخاصة
     */
    public static function modulesCatalog(): array
    {
        // الترتيب يطابق القائمة الجانبية: الأصول، أنواع الأجهزة، قطع الغيار،
        // التذاكر، التراخيص، المعامل، الجرد، الاستيراد، المواقع،
        // المستخدمون، التقارير، الإعدادات
        return [
            'assets' => [
                'label'   => 'الأصول والعُهد',
                'icon'    => 'bi-pc-display',
                'hint'    => 'الأجهزة المسجلة وعهدتها عند الموظفين',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => ['assign' => 'تعيين عهدة', 'scan' => 'مسح باركود الجهاز'],
                'danger'  => ['delete'],
            ],
            'device_types' => [
                'label'   => 'أنواع الأجهزة ومواصفاتها',
                'icon'    => 'bi-collection',
                'hint'    => 'تبويب أنواع الأجهزة داخل صفحة الأصول، والتصدير يحتاج «تصدير Excel» من التقارير',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل ودمج', 'delete' => 'حذف'],
                'special' => [],
                'danger'  => ['delete'],
            ],
            'spare_parts' => [
                'label'   => 'قطع الغيار',
                'icon'    => 'bi-tools',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => ['adjust' => 'صرف وتوريد'],
                'danger'  => ['delete'],
            ],
            'tickets' => [
                'label'   => 'البلاغات',
                'icon'    => 'bi-ticket-perforated',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل الحالة'],
                'special' => ['assign' => 'إسناد وتسكير', 'templates' => 'إدارة قوالب البلاغات السريعة',
                              'close_approve' => 'اعتماد إغلاق البلاغات العاجلة'],
                'danger'  => ['close_approve'],
            ],
            'licenses' => [
                'label'   => 'التراخيص',
                'icon'    => 'bi-patch-check',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => ['assign' => 'تفعيل وسحب مقعد'],
                'danger'  => ['delete'],
            ],
            'labs' => [
                'label'   => 'المعامل',
                'icon'    => 'bi-easel2',
                'hint'    => 'المعامل ومجموعات الأجهزة داخلها، والتصدير يحتاج «تصدير Excel» من التقارير',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة واستيراد معامل', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => [],
                'danger'  => ['delete'],
            ],
            'classrooms' => [
                'label'   => 'القاعات الدراسية',
                'icon'    => 'bi-door-open',
                'hint'    => 'القاعات وعناصر تجهيزها وجاهزيتها، والتصدير يحتاج «تصدير Excel» من التقارير',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة واستيراد قاعات', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => [],
                'danger'  => ['delete'],
            ],
            'warehouses_offices' => [
                'label'   => 'المستودعات والمكاتب',
                'icon'    => 'bi-box-seam',
                'hint'    => 'المستودعات والمكاتب وعناصر تجهيزها وجاهزيتها، والتصدير يحتاج «تصدير Excel» من التقارير',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة واستيراد مستودعات ومكاتب', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => [],
                'danger'  => ['delete'],
            ],
            'stocktake' => [
                'label'   => 'الجرد بالمسح',
                'icon'    => 'bi-qr-code-scan',
                'crud'    => ['view' => 'عرض', 'create' => 'بدء جلسة', 'edit' => 'مسح QR'],
                'special' => ['complete' => 'إكمال الجرد واعتماده'],
                'danger'  => ['complete'],
            ],
            'import' => [
                'label'   => 'الاستيراد الجماعي',
                'icon'    => 'bi-file-earmark-spreadsheet',
                'hint'    => 'استيراد الأصول من Excel؛ الحفظ ينشئ أصولاً وأنواع أجهزة',
                'crud'    => ['view' => 'عرض', 'create' => 'رفع ومعاينة'],
                'special' => ['commit' => 'حفظ الاستيراد'],
                'danger'  => ['commit'],
            ],
            'locations' => [
                'label'   => 'المواقع (مباني وكليات)',
                'icon'    => 'bi-geo-alt',
                'hint'    => 'هيكل المقرات والمباني، أما المعامل نفسها فمن قسم «المعامل»',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف'],
                'special' => [],
                'danger'  => ['delete'],
            ],
            'users' => [
                'label'   => 'الموظفون',
                'icon'    => 'bi-people',
                'crud'    => ['view' => 'عرض', 'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'تعطيل وتفعيل'],
                'special' => ['requests' => 'طلبات التسجيل (قبول ورفض)'],
                'danger'  => ['delete', 'requests'],
            ],
            'reports' => [
                'label'   => 'التقارير',
                'icon'    => 'bi-bar-chart-line',
                'hint'    => 'إنشاء التقارير الرسمية وطباعتها من «إنشاء تقارير رسمية»، وتصدير Excel يشمل الأصول وأنواع الأجهزة والمعامل وقطع الغيار والتقارير',
                'crud'    => ['view' => 'عرض التقارير'],
                'special' => ['create' => 'إنشاء تقارير رسمية', 'export' => 'تصدير Excel وطباعة التقارير', 'actions' => 'سجل الحركات', 'weekly' => 'التقرير الأسبوعي للإدارة'],
                'danger'  => [],
            ],
            'dashboard' => [
                'label'   => 'لوحة المتابعة',
                'icon'    => 'bi-grid',
                'hint'    => 'مهام اليوم ولوحة فريقي؛ لوحة فريقي لا تظهر إلا لمن لديه مرؤوسون مباشرون',
                'crud'    => [],
                'special' => ['my_day' => 'مهام اليوم', 'team' => 'لوحة فريقي'],
                'danger'  => [],
            ],
            'building_readiness' => [
                'label'   => 'خريطة جاهزية المباني',
                'icon'    => 'bi-buildings',
                'hint'    => 'تظهر المعامل أو القاعات بحسب صلاحية عرضها وعزل القسم، والتصدير والطباعة بصلاحية «تصدير Excel» من التقارير',
                'crud'    => ['view' => 'عرض الخريطة'],
                'special' => [],
                'danger'  => [],
            ],
            'ratings' => [
                'label'   => 'تقييمات رضا المستفيدين',
                'icon'    => 'bi-star-half',
                'hint'    => 'عرض التقييمات منفصل عن تعليقات المستفيدين النصية',
                'crud'    => ['view' => 'عرض التقييمات'],
                'special' => ['comments' => 'عرض تعليقات المستفيدين'],
                'danger'  => ['comments'],
            ],
            'bookings' => [
                'label'   => 'طلبات استخدام المعامل والقاعات',
                'icon'    => 'bi-calendar-check',
                'hint'    => 'العرض والإنشاء يتبعان صلاحية عرض المعامل والقاعات، وهذه الصلاحية للاعتماد فقط ولا تكفي وحدها دون كون المعتمد مديراً مباشراً أو مسؤول القسم',
                'crud'    => [],
                'special' => ['approve' => 'اعتماد طلبات الاستخدام'],
                'danger'  => ['approve'],
            ],
            'settings' => [
                'label'   => 'الإعدادات والصلاحيات',
                'icon'    => 'bi-gear',
                'crud'    => ['view' => 'عرض', 'edit' => 'تعديل الإعدادات'],
                'special' => ['roles' => 'إدارة الأدوار والصلاحيات', 'backup' => 'النسخ الاحتياطي (إنشاء وتنزيل وحذف)'],
                'danger'  => ['edit', 'roles', 'backup'],
            ],
        ];
    }

    /** كتالوج الوحدات الظاهرة حالياً (يخفي الوحدات المعطّلة مؤقتاً دون حذف صلاحياتها) */
    public static function visibleModulesCatalog(): array
    {
        if (!function_exists('featureModuleEnabled') && defined('APPROOT') && is_file(APPROOT . '/helpers/feature_flags_helper.php')) {
            require_once APPROOT . '/helpers/feature_flags_helper.php';
        }
        $catalog = self::modulesCatalog();
        foreach (array_keys($catalog) as $mod) {
            if (function_exists('featureModuleEnabled') && !featureModuleEnabled((string)$mod)) {
                unset($catalog[$mod]);
            }
        }
        return $catalog;
    }

    public static function visiblePermissionKeys(): array
    {
        $keys = [];
        foreach (self::visibleModulesCatalog() as $mod => $def) {
            foreach (array_merge($def['crud'] ?? [], $def['special'] ?? []) as $act => $lbl) {
                $keys[] = "{$mod}.{$act}";
            }
        }
        return $keys;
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
            ['superadmin', 'مشرف عام', 'صلاحيات كاملة على كل أقسام النظام وإعداداته', 'all', 1],
            ['manager', 'مدير تقنية', 'إدارة العمليات اليومية والأصول والتراخيص والتقارير', 'all', 1],
            ['labs_manager', 'مسؤول معامل', 'إدارة المعامل وأنواع الأجهزة وجولاتها وبلاغاتها وتقاريرها', 'all', 1],
            ['classrooms_manager', 'مسؤول قاعات', 'إدارة القاعات الدراسية وجولاتها وبلاغات الباركود وتقاريرها', 'all', 1],
            ['warehouses_offices_manager', 'مسؤول مستودعات ومكاتب', 'إدارة المستودعات والمكاتب وتجهيزاتها وبلاغاتها وتقاريرها', 'all', 1],
            ['technician', 'فني دعم', 'معالجة البلاغات وصيانة الأصول المحددة له', 'own', 1],
            ['storekeeper', 'أمين مخزن', 'إدارة قطع الغيار وحركات الصرف والتوريد', 'all', 1],
            ['stock_auditor', 'مسؤول جرد', 'فتح جلسات الجرد بالمسح واعتمادها، بدون صلاحية حذف', 'all', 1],
            ['auditor', 'مدقق', 'اطلاع فقط على جميع البيانات والتقارير وسجل الحركات', 'all', 1],
            ['user', 'موظف مستفيد', 'يعرض عهدته الشخصية ويرفع بلاغاته ويتابعها فقط', 'own', 1],
            ['lecturer', 'محاضر / دكتور', 'يرفع بلاغاته ويتابعها ويطلب استخدام المعامل والقاعات لنفسه فقط', 'own', 1],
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

        // تحديث أوصاف الأدوار الجاهزة القديمة إلى الصياغة الرسمية،
        // بشرط مطابقة النص القديم حرفياً حتى لا تُمس أوصاف مخصصة.
        $formalDescriptions = [
            ['auditor', 'اطلاع بس على كل البيانات والتقارير وسجل الحركات', 'اطلاع فقط على جميع البيانات والتقارير وسجل الحركات'],
            ['user', 'يشوف عهدته الشخصية ويرفع ويتابع بلاغاته بس', 'يعرض عهدته الشخصية ويرفع بلاغاته ويتابعها فقط'],
            ['lecturer', 'يرفع ويتابع بلاغاته ويحجز المعامل والقاعات لنفسه بس', 'يرفع بلاغاته ويتابعها ويطلب استخدام المعامل والقاعات لنفسه فقط'],
            ['lecturer', 'يرفع بلاغاته ويتابعها ويحجز المعامل والقاعات لنفسه فقط', 'يرفع بلاغاته ويتابعها ويطلب استخدام المعامل والقاعات لنفسه فقط'],
        ];
        foreach ($formalDescriptions as [$slug, $oldDesc, $newDesc]) {
            $this->db->query("UPDATE `roles` SET description = :new_desc
                              WHERE slug = :slug AND is_system = 1 AND description = :old_desc");
            $this->db->bind(':new_desc', $newDesc);
            $this->db->bind(':slug', $slug);
            $this->db->bind(':old_desc', $oldDesc);
            $this->db->execute();
        }

        // 3) زراعة صلاحيات كل دور جاهز (خريطة واحدة موحدة) — بالتثبيت
        //    الجديد فقط، حتى لا نطمس منحاً موجودة أصلاً بقاعدة قديمة
        if ($this->freshSeed) {
            $this->seedDefaultRolePermissions();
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
        $rows = $this->db->resultSet() ?: [];
        // العدّاد يعرض الصلاحيات الظاهرة فقط (الوحدات المعطّلة مؤقتاً مخفية
        // ومنحها محفوظة بقاعدة البيانات وتعود عند إعادة التفعيل)
        $visibleKeys = array_flip(self::visiblePermissionKeys());
        $visibleCounts = [];
        try {
            $this->db->query("SELECT role_slug, perm_key FROM role_permissions WHERE perm_key IS NOT NULL");
            foreach ($this->db->resultSet() ?: [] as $rp) {
                if (isset($visibleKeys[(string)$rp->perm_key])) {
                    $slugKey = self::normalizeRoleSlug((string)$rp->role_slug);
                    $visibleCounts[$slugKey] = ($visibleCounts[$slugKey] ?? 0) + 1;
                }
            }
        } catch (Throwable $e) {
            $visibleCounts = null;
        }
        foreach ($rows as $r) {
            if (self::normalizeRoleSlug((string)($r->slug ?? '')) === 'superadmin') {
                $r->perms_count = count($visibleKeys);
            } elseif (is_array($visibleCounts)) {
                $r->perms_count = (int)($visibleCounts[self::normalizeRoleSlug((string)($r->slug ?? ''))] ?? 0);
            }
        }
        return $rows;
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

        self::$scopeCache[$slug] = $this->expandLocationIds($roots);
        return self::$scopeCache[$slug];
    }

    /** توسيع جذور مواقع لتشمل كل فروعها بالشجرة */
    public function expandLocationIds(array $roots): array
    {
        $expanded = array_values(array_unique(array_filter(
            array_map('intval', $roots), fn($id) => $id > 0)));
        try {
            $this->db->query("SHOW COLUMNS FROM `locations`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''), $this->db->resultSet() ?: []);
            if (in_array('parent_id', $cols, true)) {
                $this->db->query("SELECT id, parent_id FROM `locations`");
                $childrenMap = [];
                foreach ($this->db->resultSet() ?: [] as $l) {
                    $childrenMap[(int)($l->parent_id ?? 0)][] = (int)$l->id;
                }
                $queue = $expanded;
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
        return array_values(array_unique($expanded));
    }

    /**
     * هل نطاق مواقع دور المنفذ يغطي نطاقاً يُراد منحه/معاينته؟
     * all يغطي الكل. locations يغطي locations جزئية منه بس.
     * own لا يقارن بـ locations: own يرى معامل/قاعات بلا تقييد
     * موقع (تصميم صفحتيهما) لكن أصوله/بلاغاته شخصية، فلا يغطي
     * نطاق مواقع ولا يغطيه نطاق مواقع؛ own يغطي own فقط.
     */
    public function roleScopeCoversScope(string $actorRole, string $mode, array $locationIds): bool
    {
        $actorRole = self::normalizeRoleSlug($actorRole);
        if ($actorRole === 'superadmin') {
            return true;
        }
        $mode = in_array($mode, ['all', 'locations', 'own'], true) ? $mode : 'all';
        try {
            $actorScope = $this->getRoleScope($actorRole);
        } catch (Throwable $e) {
            return false;
        }
        $actorMode = (string)($actorScope['mode'] ?? 'all');
        if ($actorMode === 'all') {
            return true;
        }
        if ($mode === 'all') {
            return false;
        }
        if ($actorMode === 'own' || $mode === 'own') {
            return $actorMode === $mode;
        }
        $actorExpanded = $this->getExpandedLocationIdsForRole($actorRole);
        if ($actorExpanded === null) {
            return true;
        }
        return array_diff($this->expandLocationIds($locationIds), $actorExpanded) === [];
    }

    /** هل نطاق مواقع دور المنفذ يغطي نطاق دور ثانٍ كاملاً؟ */
    public function roleScopeCoversRole(string $actorRole, string $targetRole): bool
    {
        if (self::normalizeRoleSlug($targetRole) === 'superadmin') {
            return self::normalizeRoleSlug($actorRole) === 'superadmin';
        }
        try {
            $targetScope = $this->getRoleScope($targetRole);
        } catch (Throwable $e) {
            return false;
        }
        return $this->roleScopeCoversScope(
            $actorRole, (string)($targetScope['mode'] ?? 'all'),
            (array)($targetScope['location_ids'] ?? []));
    }

    /**
     * صلاحيات مستخدم الفعلية كاملة: دور + استثناءات فردية سارية
     * (allow يضيف وdeny يسحب)، شاملة المفاتيح المخفية مؤقتاً،
     * لأن إعادة كلمة المرور/المعاينة تنقل الحساب كله لا الظاهر بس.
     */
    public function getEffectivePermissionKeys(int $userId, string $roleSlug): array
    {
        $slug = self::normalizeRoleSlug($roleSlug);
        if ($slug === 'superadmin') {
            return self::allPermissionKeys();
        }
        $effective = array_flip($this->getRolePermissionKeys($slug));
        if ($userId > 0) {
            // قراءة مباشرة لا getUserOverrides: فشل القراءة هنا لازم
            // يوقف قراراً أمنياً (إعادة مرور/معاينة) لا يخفي استثناءً
            $this->db->query("SELECT perm_key, effect FROM user_permissions
                              WHERE user_id = :uid
                                AND (expires_at IS NULL OR expires_at > NOW())");
            $this->db->bind(':uid', $userId);
            foreach ($this->db->resultSet() ?: [] as $ov) {
                if (($ov->effect ?? '') === 'allow') {
                    $effective[(string)$ov->perm_key] = true;
                } else {
                    unset($effective[(string)$ov->perm_key]);
                }
            }
        }
        return array_values(array_intersect(array_keys($effective), self::allPermissionKeys()));
    }

    private static function departmentSectionForRole(string $roleSlug): ?string
    {
        $slug = self::normalizeRoleSlug($roleSlug);
        if ($slug === 'classrooms_manager') return 'classrooms';
        if ($slug === 'labs_manager') return 'labs';
        if ($slug === 'warehouses_offices_manager') return 'warehouses_offices';
        return null;
    }

    /**
     * هل المنفذ أقوى من الهدف أو مساوٍ له بكل وجه ينقله الحساب:
     * الصلاحيات الفعلية (بالاستثناءات) + نطاق المواقع + عزل القسم؟
     * شرط إعادة تعيين كلمة مرور غيره ومعاينة حسابه: بدونه يأخذ
     * المنفذ صلاحيات/نطاقاً ما عنده إياه عبر حساب الهدف.
     */
    public function actorCoversUser(int $actorId, string $actorRole, int $targetId, string $targetRole): bool
    {
        $actorRole  = self::normalizeRoleSlug($actorRole);
        $targetRole = self::normalizeRoleSlug($targetRole);
        if ($actorRole === 'superadmin') {
            return true;
        }
        if ($targetRole === 'superadmin' || $actorId <= 0 || $targetId <= 0) {
            return false;
        }
        // مسؤول قسم لا يغطي حساباً يرى القسم الثاني أو بلا عزل قسم
        $actorSection = self::departmentSectionForRole($actorRole);
        if ($actorSection !== null
            && self::departmentSectionForRole($targetRole) !== $actorSection) {
            return false;
        }
        try {
            $actorPerms  = $this->getEffectivePermissionKeys($actorId, $actorRole);
            $targetPerms = $this->getEffectivePermissionKeys($targetId, $targetRole);
        } catch (Throwable $e) {
            return false;
        }
        if (array_diff($targetPerms, $actorPerms) !== []) {
            return false;
        }
        return $this->roleScopeCoversRole($actorRole, $targetRole);
    }

    /**
     * مسح استثناءات allow سارية: كلها ($onlyBeyondRoleSlug فارغ،
     * عند تعطيل الحساب حتى لا ترجع عند تفعيله)، أو ما يتجاوز دوراً
     * جديداً (عند تخفيض الدور حتى لا يبقى التخفيض شكلياً).
     * استثناءات deny تقييدية وتبقى. يرجع عدد الممسوح للتنبيه.
     */
    public function clearAllowOverrides(int $userId, string $onlyBeyondRoleSlug = ''): int
    {
        if ($userId <= 0) {
            return 0;
        }
        try {
            $keep = $onlyBeyondRoleSlug !== ''
                ? $this->getRolePermissionKeys($onlyBeyondRoleSlug) : [];
            $ids = [];
            foreach ($this->getUserOverrides($userId) as $ov) {
                if ((int)($ov->is_expired ?? 0) === 1
                    || ($ov->effect ?? '') !== 'allow') {
                    continue;
                }
                if ($onlyBeyondRoleSlug !== ''
                    && in_array((string)$ov->perm_key, $keep, true)) {
                    continue;
                }
                $ids[] = (int)$ov->id;
            }
            if ($ids === []) {
                return 0;
            }
            $placeholders = [];
            foreach ($ids as $i => $oid) {
                $placeholders[] = ':ov' . $i;
            }
            $this->db->query("DELETE FROM user_permissions WHERE user_id = :uid AND id IN ("
                . implode(',', $placeholders) . ")");
            $this->db->bind(':uid', $userId);
            foreach ($ids as $i => $oid) {
                $this->db->bind(':ov' . $i, $oid);
            }
            $this->db->execute();
            return count($ids);
        } catch (Throwable $e) {
            return 0;
        }
    }

    public function createRole(string $nameAr, string $description, string $cloneFromSlug = ''): array
    {
        $nameAr = trim($nameAr);
        if ($nameAr === '') {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_role_name_enter') : 'يرجى إدخال اسم الدور')];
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

        return ['ok' => true, 'slug' => $slug, 'message' => (function_exists('t') ? t('msg_role_created', ['name' => $nameAr]) : "تم إنشاء الدور ({$nameAr})")];
    }

    public function deleteRole(string $slug): array
    {
        $slug = self::normalizeRoleSlug($slug);
        $role = $this->getRoleBySlug($slug);
        if (!$role) {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_role_not_found_simple') : 'الدور غير موجود')];
        }
        if ((int)($role->is_system ?? 0) === 1 || $slug === 'superadmin') {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_role_delete_core') : 'لا يمكن حذف الأدوار الأساسية في النظام')];
        }

        $this->db->query("SELECT COUNT(*) AS cnt FROM users WHERE LOWER(COALESCE(role,'')) COLLATE utf8mb4_general_ci = :slug");
        $this->db->bind(':slug', $slug);
        if ((int)($this->db->single()->cnt ?? 0) > 0) {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_role_delete_has_users') : 'لا يمكن حذف الدور لارتباط موظفين به حالياً')];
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

        return ['ok' => true, 'message' => (function_exists('t') ? t('msg_role_deleted') : 'تم حذف الدور')];
    }

    /**
     * جلب جميع الاستثناءات الفردية لموظف محدد (السارية والمنتهية)
     */
    public function getUserOverrides(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $this->db->query("SELECT up.*,
                                     p.label_ar AS perm_label,
                                     p.module AS perm_module,
                                     g.name AS granted_by_name,
                                     CASE
                                       WHEN up.expires_at IS NOT NULL AND up.expires_at <= NOW() THEN 1
                                       ELSE 0
                                     END AS is_expired
                              FROM user_permissions up
                              LEFT JOIN permissions p
                                ON p.perm_key COLLATE utf8mb4_general_ci = up.perm_key COLLATE utf8mb4_general_ci
                              LEFT JOIN users g ON g.id = up.granted_by
                              WHERE up.user_id = :uid
                              ORDER BY is_expired ASC, up.id DESC");
            $this->db->bind(':uid', $userId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }


    /** الصلاحيات الحساسة لصفحة المراجعة: خطرة بالكتالوج + اعتمادات وتصدير وتعليقات. */
    public static function sensitivePermissionKeys(): array
    {
        $keys = ['settings.view', 'settings.edit', 'settings.roles', 'settings.backup',
            'users.delete', 'users.requests', 'reports.export', 'reports.actions',
            'ratings.comments', 'tickets.templates', 'tickets.close_approve',
            'bookings.approve'];
        foreach (self::modulesCatalog() as $mod => $def) {
            foreach (($def['danger'] ?? []) as $act) {
                $keys[] = $mod . '.' . $act;
            }
        }
        return array_values(array_intersect(
            array_unique($keys), self::visiblePermissionKeys()));
    }

    /**
     * مراجعة الصلاحيات الحساسة: لكل صلاحية من يحملها فعلياً ولماذا
     * (دور أساسي أو استثناء فردي بسببه وانتهائه أو مشرف عام)، مع
     * تنبيه تجاوز: صلاحية حساسة خارج افتراضي الدور الجاهز، أو منح
     * فردي حساس، أو اعتماد بلا مرؤوسين ولا قسم. قراءة فقط.
     */
    public function permissionReview(): array
    {
        $sensitive = self::sensitivePermissionKeys();
        $users = [];
        $rolePerms = [];
        $overrides = [];
        $managerIds = [];
        try {
            $this->db->query("SELECT id, name, username, role, manager_id,
                                     COALESCE(is_active, 1) AS is_active
                              FROM users ORDER BY name ASC");
            $users = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {}
        try {
            $this->db->query("SELECT role_slug, perm_key FROM role_permissions
                              WHERE perm_key IS NOT NULL");
            foreach ($this->db->resultSet() ?: [] as $rp) {
                $rolePerms[self::normalizeRoleSlug((string)$rp->role_slug)]
                    [(string)$rp->perm_key] = true;
            }
        } catch (Throwable $e) {}
        foreach ($this->getAllActiveOverrides() as $ov) {
            $overrides[(int)$ov->user_id][(string)$ov->perm_key] = $ov;
        }
        foreach ($users as $u) {
            if ((int)($u->manager_id ?? 0) > 0) {
                $managerIds[(int)$u->manager_id] = true;
            }
        }
        $sectionRoles = ['labs_manager', 'classrooms_manager',
            'warehouses_offices_manager', 'manager'];
        $rows = [];
        $warningCount = 0;
        foreach ($sensitive as $permKey) {
            $holders = [];
            foreach ($users as $u) {
                if ((int)($u->is_active ?? 1) !== 1) {
                    continue;
                }
                $uid = (int)$u->id;
                $slug = self::normalizeRoleSlug((string)($u->role ?? 'user'));
                $override = $overrides[$uid][$permKey] ?? null;
                $source = '';
                $reason = '';
                $expires = '';
                if ($slug === 'superadmin') {
                    $source = 'superadmin';
                } elseif ($override !== null) {
                    if (($override->effect ?? '') !== 'allow') {
                        continue;
                    }
                    $source = 'override';
                    $reason = trim((string)($override->reason ?? ''));
                    $expires = trim((string)($override->expires_at ?? ''));
                } elseif (!empty($rolePerms[$slug][$permKey])) {
                    $source = 'role';
                } else {
                    continue;
                }
                $warnings = [];
                $defaults = self::defaultPermissionsFor($slug);
                if ($source === 'role' && $defaults !== null
                    && !in_array($permKey, $defaults, true)) {
                    $warnings[] = 'beyond_default';
                }
                if ($source === 'override') {
                    $warnings[] = 'individual_grant';
                    if ($reason === '') {
                        $warnings[] = 'no_reason';
                    }
                }
                if (in_array($permKey, ['tickets.close_approve', 'bookings.approve'], true)
                    && $slug !== 'superadmin'
                    && !isset($managerIds[$uid])
                    && !in_array($slug, $sectionRoles, true)) {
                    $warnings[] = 'approve_without_team';
                }
                if ($slug === 'lecturer') {
                    $warnings[] = 'lecturer_sensitive';
                }
                $warningCount += count($warnings);
                $holders[] = [
                    'user' => $u, 'role_slug' => $slug, 'source' => $source,
                    'reason' => $reason, 'expires_at' => $expires,
                    'warnings' => $warnings,
                ];
            }
            $rows[] = ['perm_key' => $permKey, 'holders' => $holders];
        }
        return ['rows' => $rows, 'warning_count' => $warningCount,
                'sensitive_count' => count($sensitive)];
    }

    /**
     * جلب كافة التفويضات والاستثناءات السارية حالياً على مستوى النظام
     */
    public function getAllActiveOverrides(): array
    {
        try {
            $this->db->query("SELECT up.*,
                                     u.name AS user_name,
                                     u.role AS user_role,
                                     p.label_ar AS perm_label,
                                     p.module AS perm_module
                              FROM user_permissions up
                              INNER JOIN users u ON u.id = up.user_id
                              LEFT JOIN permissions p
                                ON p.perm_key COLLATE utf8mb4_general_ci = up.perm_key COLLATE utf8mb4_general_ci
                              WHERE up.expires_at IS NULL OR up.expires_at > NOW()
                              ORDER BY up.id DESC");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * حفظ أو تحديث استثناء فردي لموظف
     */
    public function saveUserOverride(
        int $userId,
        string $permKey,
        string $effect,
        ?string $expiresAt,
        string $reason,
        int $grantedBy
    ): array {
        $permKey = trim($permKey);
        $effect  = ($effect === 'deny') ? 'deny' : 'allow';
        $reason  = trim($reason);

        if ($userId <= 0 || !in_array($permKey, self::allPermissionKeys(), true)) {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_role_override_invalid_data') : 'بيانات الموظف أو مفتاح الصلاحية غير صحيحة')];
        }

        $formattedExpiry = null;
        if ($expiresAt !== null && trim($expiresAt) !== '') {
            $ts = strtotime(str_replace('T', ' ', trim($expiresAt)));
            if ($ts === false) {
                return ['ok' => false, 'message' => (function_exists('t') ? t('msg_role_override_expiry_format') : 'صيغة تاريخ الانتهاء غير صحيحة')];
            }
            if ($ts <= time()) {
                return ['ok' => false, 'message' => (function_exists('t') ? t('msg_role_override_expiry_future') : 'يجب أن يكون تاريخ انتهاء الصلاحية الخاصة في المستقبل')];
            }
            $formattedExpiry = date('Y-m-d H:i:s', $ts);
        }

        try {
            $this->db->query("INSERT INTO user_permissions (user_id, perm_key, effect, expires_at, reason, granted_by)
                              VALUES (:uid, :pk, :eff, :exp, :rsn, :gby)
                              ON DUPLICATE KEY UPDATE
                                effect = VALUES(effect),
                                expires_at = VALUES(expires_at),
                                reason = VALUES(reason),
                                granted_by = VALUES(granted_by),
                                created_at = CURRENT_TIMESTAMP");
            $this->db->bind(':uid', $userId);
            $this->db->bind(':pk', $permKey);
            $this->db->bind(':eff', $effect);
            $this->db->bind(':exp', $formattedExpiry);
            $this->db->bind(':rsn', $reason !== '' ? $reason : null);
            $this->db->bind(':gby', $grantedBy > 0 ? $grantedBy : null);
            $this->db->execute();

            return ['ok' => true, 'message' => (function_exists('t') ? t('msg_role_override_saved') : 'تم حفظ الصلاحية الخاصة.')];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_role_override_save_failed') : 'تعذّر حفظ الصلاحية الخاصة.')];
        }
    }

    /**
     * إلغاء استثناء فردي وإرجاع بياناته لتسجيلها في سجل التدقيق
     */
    public function revokeUserOverride(int $overrideId)
    {
        if ($overrideId <= 0) {
            return null;
        }
        try {
            $this->db->query("SELECT up.*, u.name AS user_name
                              FROM user_permissions up
                              LEFT JOIN users u ON u.id = up.user_id
                              WHERE up.id = :id LIMIT 1");
            $this->db->bind(':id', $overrideId);
            $row = $this->db->single();
            if (!$row) {
                return null;
            }

            $this->db->query("DELETE FROM user_permissions WHERE id = :id");
            $this->db->bind(':id', $overrideId);
            $this->db->execute();

            return $row;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * حساب مصفوفة الصلاحيات الفعلية النهائية لموظف مع بيان مصدر كل صلاحية
     */
    public function getUserEffectiveDetails(int $userId, string $roleSlug): array
    {
        $slug      = self::normalizeRoleSlug($roleSlug);
        $rolePerms = $this->getRolePermissionKeys($slug);
        $overrides = $this->getUserOverrides($userId);

        $activeMap = [];
        foreach ($overrides as $ov) {
            if ((int)($ov->is_expired ?? 0) === 0) {
                $activeMap[(string)$ov->perm_key] = $ov;
            }
        }

        $effective = [];
        // العرض والعدّاد للصلاحيات الظاهرة فقط (المعطّلة مؤقتاً مخفية)
        foreach (self::visiblePermissionKeys() as $pk) {
            if ($slug === 'superadmin') {
                $effective[$pk] = ['allowed' => true, 'source' => 'superadmin'];
                continue;
            }

            if (isset($activeMap[$pk])) {
                $isAllow = ($activeMap[$pk]->effect === 'allow');
                $effective[$pk] = [
                    'allowed'    => $isAllow,
                    'source'     => $isAllow ? 'override_allow' : 'override_deny',
                    'expires_at' => $activeMap[$pk]->expires_at,
                    'reason'     => $activeMap[$pk]->reason,
                ];
            } else {
                $inRole = in_array($pk, $rolePerms, true);
                $effective[$pk] = [
                    'allowed' => $inRole,
                    'source'  => $inRole ? 'role' : 'none',
                ];
            }
        }

        return [
            'role_perms' => $rolePerms,
            'overrides'  => $overrides,
            'effective'  => $effective,
        ];
    }
}