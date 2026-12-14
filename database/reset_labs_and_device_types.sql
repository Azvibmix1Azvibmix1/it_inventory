-- ============================================================
-- تصفير المعامل وأنواع الأجهزة فقط
-- يبقى: الحسابات، الصلاحيات، الإعدادات، الأصول/العهد، التذاكر
-- قبل التشغيل: خذ نسخة احتياطية من صفحة الإعدادات بالموقع
-- التشغيل: phpMyAdmin > اختر قاعدة بيانات الموقع > SQL > الصق وشغّل
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- فك ارتباط الأصول بأنواع الأجهزة (الأصول نفسها تبقى)
UPDATE assets SET spec_id = NULL WHERE spec_id IS NOT NULL;

-- حذف مجموعات المعامل ثم المعامل
DELETE FROM lab_device_groups;
DELETE FROM labs;

-- حذف أنواع الأجهزة
DELETE FROM device_specs;

-- حذف مواقع المعامل والمقرات التي أنشأتها المزامنة
-- (مواقع من نوع Lab، والمقرات الرئيسية التي لم يعد تحتها شيء)
DELETE FROM locations WHERE type = 'Lab';
DELETE l FROM locations l
LEFT JOIN locations c ON c.parent_id = l.id
LEFT JOIN assets a ON a.location_id = l.id
WHERE l.parent_id IS NULL AND c.id IS NULL AND a.id IS NULL
  AND l.type = 'College';

-- إعادة ترقيم الجداول من 1
ALTER TABLE lab_device_groups AUTO_INCREMENT = 1;
ALTER TABLE labs AUTO_INCREMENT = 1;
ALTER TABLE device_specs AUTO_INCREMENT = 1;

-- مسح ختم تنظيف الصيغ ليعمل من جديد بعد الاستيراد
DELETE FROM system_settings WHERE setting_key = 'spec_format_normalize_v1';

SET FOREIGN_KEY_CHECKS = 1;

-- بعدها: افتح صفحة المعامل واستورد ملف الحصر من جديد،
-- وأنواع الأجهزة تنشأ تلقائياً من الاستيراد.
