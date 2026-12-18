<?php
// app/helpers/rate_limit_helper.php
//
// حدّ معدّل خفيف بقاعدة البيانات (نافذة ثابتة) للنهايات الحساسة
// والثقيلة: تسجيل، دخول QR، بلاغات QR، بحث، تصدير، طباعة، نسخ احتياطي.
//
// قرارات مقصودة:
// - المعرّف (بريد/رقم/مستخدم/IP) ما ينحفظ نصاً: ينحفظ SHA-256 له بس،
//   فجدول الحدود ما يصير نسخة ثانية من بيانات الناس.
// - الجدول ينشأ تلقائياً أول استخدام (نفس نمط login_attempts و
//   qr_verification_codes)، فما فيه خطوة ترحيل يدوية على XAMPP أو
//   InfinityFree.
// - لو فشل إنشاء الجدول أو الاستعلام (صلاحيات/ترحيل نصفه ماشي) نفتح
//   الباب ونوثّق بالسجل بدل ما نكسر الدخول أو بلاغات القاعات: الحدود
//   هنا طبقة تخفيف إساءة، والحمايات الأساسية (قفل الدخول، رموز QR
//   المهشّمة وحدود إرسالها) تبقى شغالة بجداولها الخاصة وتفشل مغلقة
//   حيث كانت كذلك أصلاً.

if (!function_exists('rateLimitClientIp')) {
    /** IP العميل من REMOTE_ADDR فقط: ترويسات البروكسي قابلة للتزوير. */
    function rateLimitClientIp(): string
    {
        return mb_substr(trim((string)($_SERVER['REMOTE_ADDR'] ?? '')), 0, 64);
    }
}

if (!function_exists('rateLimitDb')) {
    /** اتصال قاعدة البيانات أو null لو مو متاح (بدون كسر الطلب). */
    function rateLimitDb()
    {
        static $db = null;
        static $tried = false;
        if ($tried) {
            return $db;
        }
        $tried = true;
        try {
            if (!class_exists('Database')) {
                $file = (defined('APPROOT') ? APPROOT : dirname(__DIR__)) . '/libraries/Database.php';
                if (is_file($file)) {
                    require_once $file;
                }
            }
            if (class_exists('Database')) {
                $db = new Database();
            }
        } catch (Throwable $e) {
            error_log('[rateLimitDb] ' . $e->getMessage());
            $db = null;
        }
        return $db;
    }
}

if (!function_exists('rateLimitEnsureTable')) {
    function rateLimitEnsureTable($db): bool
    {
        static $done = false;
        static $ok = false;
        if ($done) {
            return $ok;
        }
        $done = true;
        try {
            $db->query("CREATE TABLE IF NOT EXISTS `rate_limits` (
                `bucket` VARCHAR(64) NOT NULL,
                `key_hash` CHAR(64) NOT NULL,
                `window_start` INT UNSIGNED NOT NULL DEFAULT 0,
                `hits` INT UNSIGNED NOT NULL DEFAULT 0,
                `updated_at` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`bucket`, `key_hash`),
                KEY `idx_rate_limits_updated` (`updated_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $db->execute();
            $ok = true;
        } catch (Throwable $e) {
            error_log('[rateLimitEnsureTable] ' . $e->getMessage());
            $ok = false;
        }
        return $ok;
    }
}

if (!function_exists('rateLimitWindowStart')) {
    /** بداية النافذة الثابتة الحالية (محاذاة على حدود النافذة). */
    function rateLimitWindowStart(int $now, int $windowSeconds): int
    {
        $windowSeconds = max(1, $windowSeconds);
        return $now - ($now % $windowSeconds);
    }
}

if (!function_exists('rateLimitHit')) {
    /**
     * يسجّل محاولة ويرجع ['allowed' => bool, 'retry_after' => ثواني,
     * 'hits' => عدد محاولات النافذة]. الزيادة ذرّية بـ upsert واحد:
     * لو النافذة قديمة يبدأ العد من 1، وإلا يزيد 1 (ترتيب الإسناد في
     * MySQL من اليسار لليمين، فـ hits تقرأ window_start القديمة).
     */
    function rateLimitHit(string $bucket, string $identifier, int $limit, int $windowSeconds): array
    {
        $limit = max(1, $limit);
        $windowSeconds = max(1, $windowSeconds);
        $now = time();
        $windowStart = rateLimitWindowStart($now, $windowSeconds);
        $allowed = ['allowed' => true, 'retry_after' => 0, 'hits' => 0];

        $db = rateLimitDb();
        if ($db === null || !rateLimitEnsureTable($db)) {
            return $allowed; // فشل مفتوح: ما نكسر الموقع عشان جدول حدود
        }

        try {
            $keyHash = hash('sha256', $identifier);
            $db->query("INSERT INTO rate_limits (bucket, key_hash, window_start, hits, updated_at)
                        VALUES (:bucket, :key_hash, :ws, 1, :now)
                        ON DUPLICATE KEY UPDATE
                            hits = IF(window_start < :ws2, 1, hits + 1),
                            window_start = IF(window_start < :ws3, :ws4, window_start),
                            updated_at = :now2");
            $db->bind(':bucket', mb_substr($bucket, 0, 64));
            $db->bind(':key_hash', $keyHash);
            $db->bind(':ws', $windowStart);
            $db->bind(':ws2', $windowStart);
            $db->bind(':ws3', $windowStart);
            $db->bind(':ws4', $windowStart);
            $db->bind(':now', $now);
            $db->bind(':now2', $now);
            $db->execute();

            $db->query("SELECT hits, window_start FROM rate_limits
                        WHERE bucket = :bucket AND key_hash = :key_hash LIMIT 1");
            $db->bind(':bucket', mb_substr($bucket, 0, 64));
            $db->bind(':key_hash', $keyHash);
            $row = $db->single();
            $hits = $row ? (int)$row->hits : 1;
            $rowWindow = $row ? (int)$row->window_start : $windowStart;

            // تنظيف خفيف عشوائي: صفوف ما تحركت من أسبوع ما عاد لها لزوم
            if (random_int(1, 200) === 1) {
                $db->query("DELETE FROM rate_limits WHERE updated_at < :cutoff");
                $db->bind(':cutoff', $now - 7 * 86400);
                $db->execute();
            }

            if ($hits > $limit) {
                return [
                    'allowed' => false,
                    'retry_after' => max(1, $rowWindow + $windowSeconds - $now),
                    'hits' => $hits,
                ];
            }
            return ['allowed' => true, 'retry_after' => 0, 'hits' => $hits];
        } catch (Throwable $e) {
            error_log('[rateLimitHit] ' . $e->getMessage());
            return $allowed;
        }
    }
}

if (!function_exists('rateLimitStatus')) {
    /**
     * يفحص بدون ما يسجّل محاولة (لقفل الدخول: نسجّل الفشل بس،
     * والفحص قبل المحاولة ما يستهلك من الحد).
     */
    function rateLimitStatus(string $bucket, string $identifier, int $limit, int $windowSeconds): array
    {
        $limit = max(1, $limit);
        $windowSeconds = max(1, $windowSeconds);
        $now = time();
        $windowStart = rateLimitWindowStart($now, $windowSeconds);
        $allowed = ['allowed' => true, 'retry_after' => 0, 'hits' => 0];

        $db = rateLimitDb();
        if ($db === null || !rateLimitEnsureTable($db)) {
            return $allowed;
        }

        try {
            $db->query("SELECT hits, window_start FROM rate_limits
                        WHERE bucket = :bucket AND key_hash = :key_hash LIMIT 1");
            $db->bind(':bucket', mb_substr($bucket, 0, 64));
            $db->bind(':key_hash', hash('sha256', $identifier));
            $row = $db->single();
            if (!$row || (int)$row->window_start < $windowStart) {
                return $allowed;
            }
            $hits = (int)$row->hits;
            if ($hits >= $limit) {
                return [
                    'allowed' => false,
                    'retry_after' => max(1, (int)$row->window_start + $windowSeconds - $now),
                    'hits' => $hits,
                ];
            }
            return ['allowed' => true, 'retry_after' => 0, 'hits' => $hits];
        } catch (Throwable $e) {
            error_log('[rateLimitStatus] ' . $e->getMessage());
            return $allowed;
        }
    }
}

if (!function_exists('rateLimitRetryMinutes')) {
    /** دقائق الانتظار للعرض على المستخدم (دقيقة على الأقل). */
    function rateLimitRetryMinutes(int $retryAfterSeconds): int
    {
        return max(1, (int)ceil(max(0, $retryAfterSeconds) / 60));
    }
}

if (!function_exists('rateLimitActorKey')) {
    /** مفتاح الحد للمستخدم المسجل، وبالـ IP لو ما فيه جلسة. */
    function rateLimitActorKey(): string
    {
        $uid = (int)($_SESSION['user_id'] ?? 0);
        return $uid > 0 ? 'user:' . $uid : 'ip:' . rateLimitClientIp();
    }
}
