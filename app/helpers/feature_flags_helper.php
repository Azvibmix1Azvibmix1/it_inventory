<?php
/**
 * أعلام تعطيل مؤقت لوحدات كاملة دون حذف كودها أو بياناتها.
 * لإعادة التفعيل: عرّف الثابت بقيمة true في config.php قبل تحميل المساعدات،
 * أو غيّر القيمة الافتراضية هنا إلى true.
 */
if (!defined('FEATURE_LICENSES_ENABLED')) {
    define('FEATURE_LICENSES_ENABLED', false);
}
if (!defined('FEATURE_STOCKTAKE_ENABLED')) {
    define('FEATURE_STOCKTAKE_ENABLED', false);
}
if (!defined('FEATURE_ARCHIVE_ENABLED')) {
    define('FEATURE_ARCHIVE_ENABLED', false);
}

if (!function_exists('featureLicensesEnabled')) {
    function featureLicensesEnabled(): bool
    {
        return FEATURE_LICENSES_ENABLED === true;
    }
}

if (!function_exists('featureStocktakeEnabled')) {
    function featureStocktakeEnabled(): bool
    {
        return FEATURE_STOCKTAKE_ENABLED === true;
    }
}

if (!function_exists('featureArchiveEnabled')) {
    function featureArchiveEnabled(): bool
    {
        return FEATURE_ARCHIVE_ENABLED === true;
    }
}

if (!function_exists('featureModuleEnabled')) {
    function featureModuleEnabled(string $module): bool
    {
        if ($module === 'licenses') return featureLicensesEnabled();
        if ($module === 'stocktake') return featureStocktakeEnabled();
        if ($module === 'archive') return featureArchiveEnabled();
        return true;
    }
}
