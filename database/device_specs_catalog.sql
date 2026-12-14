-- ============================================================
-- كتالوج مواصفات الأجهزة (device_specs)
-- اختياري: الكود ينشئ الجدول والأعمدة تلقائياً عند أول تشغيل،
-- لكن تقدر تشغّل هذا الملف بنفسك من phpMyAdmin (تبويب SQL).
-- آمن لإعادة التشغيل: ما يحذف بيانات ولا يكرر بطاقات.
-- ============================================================

CREATE TABLE IF NOT EXISTS `device_specs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(190) NOT NULL,
  `brand` VARCHAR(190) NOT NULL DEFAULT '',
  `type` VARCHAR(190) NOT NULL DEFAULT '',
  `cpu` VARCHAR(190) NOT NULL DEFAULT '',
  `gpu` VARCHAR(190) NOT NULL DEFAULT '',
  `ram` VARCHAR(100) NOT NULL DEFAULT '',
  `storage` VARCHAR(100) NOT NULL DEFAULT '',
  `psu` VARCHAR(100) NOT NULL DEFAULT '',
  `os` VARCHAR(190) NOT NULL DEFAULT '',
  `network` VARCHAR(100) NOT NULL DEFAULT '',
  `notes` TEXT NULL,
  `spec_hash` CHAR(40) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_device_spec_hash` (`spec_hash`),
  KEY `idx_device_spec_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- إضافة الأعمدة إن لم تكن موجودة (assets + lab_device_groups)
DELIMITER $$
DROP PROCEDURE IF EXISTS `add_col_if_missing`$$
CREATE PROCEDURE `add_col_if_missing`(IN p_table VARCHAR(64), IN p_col VARCHAR(64), IN p_def VARCHAR(255))
BEGIN
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table)
     AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND COLUMN_NAME = p_col) THEN
    SET @ddl = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_col, '` ', p_def);
    PREPARE stmt FROM @ddl;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END$$
DELIMITER ;

CALL add_col_if_missing('assets', 'spec_id', 'INT UNSIGNED NULL');
CALL add_col_if_missing('assets', 'cpu', 'VARCHAR(190) NOT NULL DEFAULT ''''');
CALL add_col_if_missing('assets', 'gpu', 'VARCHAR(190) NOT NULL DEFAULT ''''');
CALL add_col_if_missing('assets', 'ram', 'VARCHAR(100) NOT NULL DEFAULT ''''');
CALL add_col_if_missing('assets', 'storage', 'VARCHAR(100) NOT NULL DEFAULT ''''');
CALL add_col_if_missing('assets', 'psu', 'VARCHAR(100) NOT NULL DEFAULT ''''');
CALL add_col_if_missing('assets', 'os', 'VARCHAR(190) NOT NULL DEFAULT ''''');
CALL add_col_if_missing('assets', 'network', 'VARCHAR(100) NOT NULL DEFAULT ''''');
CALL add_col_if_missing('lab_device_groups', 'spec_id', 'INT UNSIGNED NULL');

DROP PROCEDURE IF EXISTS `add_col_if_missing`;

-- تعبئة الكتالوج من مجموعات المعامل الحالية (بدون تكرار)
-- البصمة مطابقة لصيغة الكود: SHA1(name|brand|type|cpu|gpu|ram|storage|psu|os|network) بحروف صغيرة
INSERT IGNORE INTO `device_specs`
  (`name`, `brand`, `type`, `cpu`, `gpu`, `ram`, `storage`, `psu`, `os`, `network`, `spec_hash`)
SELECT
  TRIM(g.`device_type`), '', '',
  TRIM(g.`cpu`), TRIM(g.`gpu`), TRIM(g.`ram`), TRIM(g.`storage`),
  TRIM(g.`psu`), TRIM(g.`os`), TRIM(g.`network`),
  SHA1(CONCAT_WS('|',
    LOWER(TRIM(g.`device_type`)), '', '',
    LOWER(TRIM(g.`cpu`)), LOWER(TRIM(g.`gpu`)), LOWER(TRIM(g.`ram`)),
    LOWER(TRIM(g.`storage`)), LOWER(TRIM(g.`psu`)),
    LOWER(TRIM(g.`os`)), LOWER(TRIM(g.`network`))))
FROM `lab_device_groups` g
WHERE TRIM(g.`device_type`) <> '';

-- ربط مجموعات المعامل ببطاقاتها
UPDATE `lab_device_groups` g
JOIN `device_specs` ds
  ON ds.`spec_hash` = SHA1(CONCAT_WS('|',
    LOWER(TRIM(g.`device_type`)), '', '',
    LOWER(TRIM(g.`cpu`)), LOWER(TRIM(g.`gpu`)), LOWER(TRIM(g.`ram`)),
    LOWER(TRIM(g.`storage`)), LOWER(TRIM(g.`psu`)),
    LOWER(TRIM(g.`os`)), LOWER(TRIM(g.`network`))))
SET g.`spec_id` = ds.`id`
WHERE g.`spec_id` IS NULL OR g.`spec_id` = 0;
