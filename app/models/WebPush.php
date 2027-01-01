<?php

/**
 * إشعارات تطبيق الجوال (Web Push) على PWA رِفد.
 *
 * - مفاتيح VAPID (ES256) تولّد أول تفعيل وتخزّن بملف خادمي داخل
 *   storage/push المحمي بـ.htaccess، لا بالكود ولا بالحزمة.
 * - الاشتراك لكل مستخدم/جهاز بموافقته من الواجهة، ويحذف عند
 *   الإيقاف أو انتهائه (404/410 من خدمة الدفع).
 * - الحمولة مشفرة aes128gcm (RFC 8291) وتوقيع VAPID (RFC 8292)
 *   بـOpenSSL فقط، بدون مكتبات خارجية.
 * - أي غياب دعم (OpenSSL/تخزين/شبكة) يعطّل الميزة بصمت ولا
 *   يكسر الموقع.
 */
class WebPush
{
    private $db;
    private static bool $schemaChecked = false;

    /** أحداث تصل إشعار جوال: إسناد بلاغ وطلب اعتماد إغلاق فقط */
    public const PUSH_EVENTS = [
        'ticket_assigned', 'ticket_reassigned', 'ticket_closure_requested',
    ];

    public function __construct()
    {
        $this->db = new Database();
    }

    // ---------------- مفاتيح VAPID ----------------

    private function keysDir(): string
    {
        $root = defined('APPROOT') ? dirname(APPROOT) : dirname(__DIR__, 2);
        return $root . '/storage/push';
    }

    private function keysFile(): string
    {
        return $this->keysDir() . '/vapid_keys.json';
    }

    public static function base64UrlEncode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $text): string
    {
        $text = strtr(trim($text), '-_', '+/');
        $pad = strlen($text) % 4;
        if ($pad > 0) {
            $text .= str_repeat('=', 4 - $pad);
        }
        $bin = base64_decode($text, true);
        return $bin === false ? '' : $bin;
    }

    /** المفاتيح الحالية أو null إن لم تولّد بعد/تعذّرت قراءتها */
    public function keys(): ?array
    {
        $file = $this->keysFile();
        if (!is_file($file)) {
            return null;
        }
        try {
            $data = json_decode((string)file_get_contents($file), true);
        } catch (Throwable $e) {
            return null;
        }
        if (!is_array($data)
            || trim((string)($data['public_key'] ?? '')) === ''
            || trim((string)($data['private_key'] ?? '')) === '') {
            return null;
        }
        if (strlen(self::base64UrlDecode((string)$data['public_key'])) !== 65) {
            return null;
        }
        return [
            'public_key' => (string)$data['public_key'],
            'private_key' => (string)$data['private_key'],
        ];
    }

    /**
     * توليد المفاتيح عند أول تفعيل فقط. يرجع المفتاح العام
     * (base64url) أو '' إن تعذّر التوليد/الحفظ، فتتعطل الميزة
     * بوضوح بالواجهة دون كسر أي صفحة.
     */
    public function ensurePublicKey(): string
    {
        $existing = $this->keys();
        if ($existing !== null) {
            return $existing['public_key'];
        }
        if (!function_exists('openssl_pkey_new')
            || !function_exists('openssl_pkey_export')
            || !function_exists('openssl_pkey_get_details')) {
            return '';
        }
        try {
            $dir = $this->keysDir();
            if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
                return '';
            }
            // حماية المجلد مثل بقية storage: لا وصول ويب مباشر
            if (!is_file($dir . '/.htaccess')) {
                @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
            }
            if (!is_file($dir . '/index.html')) {
                @file_put_contents($dir . '/index.html', '');
            }
            // قفل توليد: طلبان متزامنان بأول تفعيل لا يولّد كلٌّ منهما
            // زوجاً ويكتب فوق الآخر فتبطل اشتراكات الأول
            $lock = @fopen($dir . '/.generate.lock', 'c');
            if ($lock !== false) {
                @flock($lock, LOCK_EX);
                $raced = $this->keys();
                if ($raced !== null) {
                    @flock($lock, LOCK_UN);
                    @fclose($lock);
                    return $raced['public_key'];
                }
            }
            $res = openssl_pkey_new([
                'private_key_type' => OPENSSL_KEYTYPE_EC,
                'curve_name' => 'prime256v1',
            ]);
            if ($res === false) {
                return '';
            }
            $privatePem = '';
            if (!openssl_pkey_export($res, $privatePem) || $privatePem === '') {
                return '';
            }
            $details = openssl_pkey_get_details($res);
            $x = str_pad((string)($details['ec']['x'] ?? ''), 32, "\0", STR_PAD_LEFT);
            $y = str_pad((string)($details['ec']['y'] ?? ''), 32, "\0", STR_PAD_LEFT);
            if (strlen($x) !== 32 || strlen($y) !== 32) {
                return '';
            }
            $publicKey = self::base64UrlEncode("\x04" . $x . $y);
            $payload = json_encode([
                'public_key' => $publicKey,
                'private_key' => $privatePem,
                'created_at' => date('c'),
            ], JSON_UNESCAPED_SLASHES);
            // كتابة ذرية نسبياً: ملف مؤقت ثم نقل، حتى لا يقرأ طلب
            // متزامن ملفاً نصف مكتوب
            $tmp = $this->keysFile() . '.tmp.' . getmypid();
            if (@file_put_contents($tmp, (string)$payload, LOCK_EX) === false) {
                return '';
            }
            @chmod($tmp, 0600);
            if (!@rename($tmp, $this->keysFile())) {
                @unlink($tmp);
                // طلب متزامن سبقنا بالتوليد: استخدم مفاتيحه
                $raced = $this->keys();
                return $raced !== null ? $raced['public_key'] : '';
            }
            @chmod($this->keysFile(), 0600);
            if (isset($lock) && $lock !== false) {
                @flock($lock, LOCK_UN);
                @fclose($lock);
            }
            return $publicKey;
        } catch (Throwable $e) {
            error_log('[WebPush::ensurePublicKey] ' . $e->getMessage());
            return '';
        }
    }

    // ---------------- الاشتراكات ----------------

    public function ensureTable(): bool
    {
        if (self::$schemaChecked) {
            return true;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `push_subscriptions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `endpoint_hash` CHAR(64) NOT NULL,
                `endpoint` TEXT NOT NULL,
                `p256dh` VARCHAR(255) NOT NULL,
                `auth` VARCHAR(255) NOT NULL,
                `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
                `failures` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `last_seen_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_push_endpoint` (`endpoint_hash`),
                KEY `idx_push_user` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if (!$this->db->execute()) {
                return false;
            }
            self::$schemaChecked = true;
            return true;
        } catch (Throwable $e) {
            error_log('[WebPush::ensureTable] ' . $e->getMessage());
            return false;
        }
    }

    /** التحقق من شكل اشتراك المتصفح قبل حفظه */
    public static function validSubscription(string $endpoint, string $p256dh, string $auth): bool
    {
        $parts = parse_url($endpoint);
        if (!is_array($parts) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = rtrim(strtolower((string)$parts['host']), '.');
        // خدمة الدفع HTTPS دائماً ومن مضيف خدمة دفع معروف فقط:
        // الخادم يرسل POST لهذا العنوان لاحقاً، فعنوان حر (داخلي أو
        // محلي أو طرف ثالث) يحوّل الإرسال لطلب من داخل الشبكة.
        if ($scheme !== 'https' || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && (int)$parts['port'] !== 443)) {
            return false;
        }
        $allowed = $host === 'fcm.googleapis.com'
            || $host === 'updates.push.services.mozilla.com';
        foreach (['.push.apple.com', '.push.services.mozilla.com',
                  '.notify.windows.com', '.wns.windows.com'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            return false;
        }
        if (strlen($endpoint) > 2000) {
            return false;
        }
        $pub = self::base64UrlDecode($p256dh);
        $secret = self::base64UrlDecode($auth);
        return strlen($pub) === 65 && $pub[0] === "\x04" && strlen($secret) >= 16;
    }

    /** حفظ/تحديث اشتراك جهاز للمستخدم (نفس الجهاز لا يتكرر) */
    public function subscribe(int $userId, string $endpoint, string $p256dh, string $auth, string $userAgent = ''): bool
    {
        if ($userId <= 0 || !self::validSubscription($endpoint, $p256dh, $auth)
            || !$this->ensureTable()) {
            return false;
        }
        try {
            $this->db->query("INSERT INTO push_subscriptions
                    (user_id, endpoint_hash, endpoint, p256dh, auth, user_agent)
                VALUES (:uid, :hash, :endpoint, :p256dh, :auth, :ua)
                ON DUPLICATE KEY UPDATE
                    user_id = VALUES(user_id), endpoint = VALUES(endpoint),
                    p256dh = VALUES(p256dh), auth = VALUES(auth),
                    user_agent = VALUES(user_agent), failures = 0");
            $this->db->bind(':uid', $userId);
            $this->db->bind(':hash', hash('sha256', $endpoint));
            $this->db->bind(':endpoint', $endpoint);
            $this->db->bind(':p256dh', $p256dh);
            $this->db->bind(':auth', $auth);
            $this->db->bind(':ua', mb_substr($userAgent, 0, 255));
            if (!$this->db->execute()) {
                return false;
            }
            // حد أجهزة معقول لكل مستخدم: الأقدم يخرج
            $this->db->query("DELETE FROM push_subscriptions
                WHERE user_id = :uid AND id NOT IN (
                    SELECT id FROM (
                        SELECT id FROM push_subscriptions
                        WHERE user_id = :uid2
                        ORDER BY last_seen_at DESC, id DESC LIMIT 10
                    ) keep_rows
                )");
            $this->db->bind(':uid', $userId);
            $this->db->bind(':uid2', $userId);
            $this->db->execute();
            return true;
        } catch (Throwable $e) {
            error_log('[WebPush::subscribe] ' . $e->getMessage());
            return false;
        }
    }

    /** إيقاف اشتراك هذا الجهاز للمستخدم الحالي فقط */
    public function unsubscribe(int $userId, string $endpoint): bool
    {
        if ($userId <= 0 || trim($endpoint) === '' || !$this->ensureTable()) {
            return false;
        }
        try {
            $this->db->query("DELETE FROM push_subscriptions
                WHERE user_id = :uid AND endpoint_hash = :hash");
            $this->db->bind(':uid', $userId);
            $this->db->bind(':hash', hash('sha256', $endpoint));
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function subscriptionsFor(int $userId): array
    {
        if (!$this->ensureTable()) {
            return [];
        }
        try {
            // اشتراكات حساب معطّل لا تُرسل ولا تبقى
            $this->db->query("SELECT ps.id, ps.endpoint, ps.p256dh, ps.auth
                FROM push_subscriptions ps
                JOIN users u ON u.id = ps.user_id
                WHERE ps.user_id = :uid AND COALESCE(u.is_active, 1) = 1
                ORDER BY ps.last_seen_at DESC LIMIT 10");
            $this->db->bind(':uid', $userId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    private function deleteSubscription(int $id): void
    {
        try {
            $this->db->query("DELETE FROM push_subscriptions WHERE id = :id");
            $this->db->bind(':id', $id);
            $this->db->execute();
        } catch (Throwable $e) {
        }
    }

    private function noteSuccess(int $id): void
    {
        try {
            // نجاح يصفّر عدّاد الإخفاق: الحذف بعد ثلاث متتالية فقط،
            // لا ثلاث متفرقة عبر أسابيع على اشتراك سليم
            $this->db->query("UPDATE push_subscriptions
                SET failures = 0 WHERE id = :id AND failures > 0");
            $this->db->bind(':id', $id);
            $this->db->execute();
        } catch (Throwable $e) {
        }
    }

    private function noteFailure(int $id): void
    {
        try {
            // ثلاث إخفاقات متتالية = اشتراك ميت عملياً، يُنظّف
            $this->db->query("UPDATE push_subscriptions
                SET failures = failures + 1 WHERE id = :id");
            $this->db->bind(':id', $id);
            $this->db->execute();
            $this->db->query("DELETE FROM push_subscriptions
                WHERE id = :id AND failures >= 3");
            $this->db->bind(':id', $id);
            $this->db->execute();
        } catch (Throwable $e) {
        }
    }

    // ---------------- التشفير والتوقيع ----------------

    /** PEM لمفتاح عام P-256 من نقطة غير مضغوطة (65 بايت) */
    private static function publicKeyPem(string $point): string
    {
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point;
        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    /**
     * تشفير حمولة aes128gcm حسب RFC 8291.
     * يرجع جسم الطلب أو '' عند أي تعذر.
     */
    public static function encryptPayload(string $payload, string $p256dh, string $auth): string
    {
        if (!function_exists('openssl_pkey_new')
            || !function_exists('openssl_pkey_derive')
            || !function_exists('openssl_encrypt')
            || !function_exists('hash_hkdf')) {
            return '';
        }
        $uaPublic = self::base64UrlDecode($p256dh);
        $authSecret = self::base64UrlDecode($auth);
        if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04"
            || strlen($authSecret) < 16) {
            return '';
        }
        try {
            $eph = openssl_pkey_new([
                'private_key_type' => OPENSSL_KEYTYPE_EC,
                'curve_name' => 'prime256v1',
            ]);
            if ($eph === false) {
                return '';
            }
            $details = openssl_pkey_get_details($eph);
            $x = str_pad((string)($details['ec']['x'] ?? ''), 32, "\0", STR_PAD_LEFT);
            $y = str_pad((string)($details['ec']['y'] ?? ''), 32, "\0", STR_PAD_LEFT);
            if (strlen($x) !== 32 || strlen($y) !== 32) {
                return '';
            }
            $asPublic = "\x04" . $x . $y;
            $shared = openssl_pkey_derive(self::publicKeyPem($uaPublic), $eph, 32);
            if ($shared === false || strlen($shared) !== 32) {
                return '';
            }
            $ikm = hash_hkdf('sha256', $shared, 32,
                "WebPush: info\0" . $uaPublic . $asPublic, $authSecret);
            $salt = random_bytes(16);
            $cek = hash_hkdf('sha256', $ikm, 16,
                "Content-Encoding: aes128gcm\0", $salt);
            $nonce = hash_hkdf('sha256', $ikm, 12,
                "Content-Encoding: nonce\0", $salt);
            $tag = '';
            // سجل واحد: الحمولة + محدد حشو 0x02
            $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm',
                $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
            if ($cipher === false || strlen($tag) !== 16) {
                return '';
            }
            return $salt . pack('N', 4096) . chr(65) . $asPublic . $cipher . $tag;
        } catch (Throwable $e) {
            return '';
        }
    }

    /** توقيع JWT VAPID بـES256 لجهة خدمة الدفع */
    private function vapidJwt(string $endpoint, array $keys): string
    {
        $parts = parse_url($endpoint);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $aud = strtolower((string)($parts['scheme'] ?? 'https')) . '://'
            . strtolower((string)$parts['host'])
            . (!empty($parts['port']) ? ':' . (int)$parts['port'] : '');
        $subject = function_exists('siteBaseUrl') ? siteBaseUrl() : '';
        if (!preg_match('#^https://#i', $subject)) {
            $subject = 'mailto:admin@' . strtolower((string)$parts['host']);
        }
        $header = self::base64UrlEncode(json_encode(
            ['typ' => 'JWT', 'alg' => 'ES256'], JSON_UNESCAPED_SLASHES));
        $claims = self::base64UrlEncode(json_encode([
            'aud' => $aud,
            'exp' => time() + 12 * 3600,
            'sub' => $subject,
        ], JSON_UNESCAPED_SLASHES));
        $signingInput = $header . '.' . $claims;
        $der = '';
        if (!function_exists('openssl_sign')
            || !openssl_sign($signingInput, $der, $keys['private_key'], OPENSSL_ALGO_SHA256)) {
            return '';
        }
        // تحويل توقيع DER إلى r||s الخام الذي يطلبه JWS
        $raw = self::derToRawSignature($der);
        return $raw === '' ? '' : $signingInput . '.' . self::base64UrlEncode($raw);
    }

    public static function derToRawSignature(string $der): string
    {
        $len = strlen($der);
        if ($len < 8 || ord($der[0]) !== 0x30) {
            return '';
        }
        $offset = 2;
        if (ord($der[1]) & 0x80) {
            $offset = 2 + (ord($der[1]) & 0x7f);
        }
        $readInt = function () use ($der, $len, &$offset): string {
            if ($offset + 2 > $len || ord($der[$offset]) !== 0x02) {
                return '';
            }
            $intLen = ord($der[$offset + 1]);
            $offset += 2;
            if ($intLen === 0 || $offset + $intLen > $len) {
                return '';
            }
            $bytes = substr($der, $offset, $intLen);
            $offset += $intLen;
            $bytes = ltrim($bytes, "\0");
            return str_pad($bytes, 32, "\0", STR_PAD_LEFT);
        };
        $r = $readInt();
        $s = $readInt();
        return (strlen($r) === 32 && strlen($s) === 32) ? $r . $s : '';
    }

    // ---------------- الإرسال ----------------

    /** إرسال HTTP واحد لخدمة الدفع، يرجع رمز الحالة أو 0 */
    private function post(string $endpoint, string $body, array $headers): int
    {
        try {
            if (function_exists('curl_init')) {
                $ch = curl_init($endpoint);
                if ($ch === false) {
                    return 0;
                }
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_HTTPHEADER => $headers,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT => 5,
                ]);
                curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                return $code;
            }
            $context = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 5,
                'ignore_errors' => true,
            ]]);
            $result = @file_get_contents($endpoint, false, $context);
            if ($result === false && empty($http_response_header)) {
                return 0;
            }
            foreach ((array)($http_response_header ?? []) as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string)$line, $m)) {
                    return (int)$m[1];
                }
            }
            return 0;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /** إرسال كل الأجهزة بالتوازي (curl_multi) أو متسلسلاً عند غيابه */
    private function postAll(array $jobs): array
    {
        $codes = array_fill(0, count($jobs), 0);
        if ($jobs === []) {
            return $codes;
        }
        if (!function_exists('curl_multi_init')) {
            foreach ($jobs as $i => $job) {
                $codes[$i] = $this->post($job['endpoint'], $job['body'], $job['headers']);
            }
            return $codes;
        }
        try {
            $multi = curl_multi_init();
            $handles = [];
            foreach ($jobs as $i => $job) {
                $ch = curl_init($job['endpoint']);
                if ($ch === false) {
                    continue;
                }
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $job['body'],
                    CURLOPT_HTTPHEADER => $job['headers'],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT => 5,
                ]);
                curl_multi_add_handle($multi, $ch);
                $handles[$i] = $ch;
            }
            $running = null;
            do {
                $status = curl_multi_exec($multi, $running);
                if ($running > 0) {
                    curl_multi_select($multi, 1.0);
                }
            } while ($running > 0 && $status === CURLM_OK);
            foreach ($handles as $i => $ch) {
                $codes[$i] = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_multi_remove_handle($multi, $ch);
                curl_close($ch);
            }
            curl_multi_close($multi);
        } catch (Throwable $e) {
            // أكواد صفر تُحسب إخفاقاً عابراً ولا تكسر الطلب الأصلي
        }
        return $codes;
    }

    /**
     * إرسال إشعار لمستخدم على كل أجهزته المشتركة.
     * الحمولة عنوان عام ورقم بلاغ ورابطه فقط، بلا محتوى حساس.
     * يرجع عدد الأجهزة التي قُبل لها الإشعار.
     */
    public function sendToUser(int $userId, string $title, string $body, string $url, string $tag, string $urgency = 'normal'): int
    {
        $keys = $this->keys();
        if ($userId <= 0 || $keys === null) {
            return 0;
        }
        $payload = json_encode([
            'title' => mb_substr($title, 0, 120),
            'body' => mb_substr($body, 0, 200),
            'url' => $url,
            'tag' => mb_substr($tag, 0, 64),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false || strlen($payload) > 3000) {
            return 0;
        }
        // تجهيز كل الأجهزة ثم إرسالها بالتوازي: إرسال متسلسل لعشرة
        // أجهزة بطيئة كان يعلّق طلب إسناد/اعتماد البلاغ عشرات الثواني
        $jobs = [];
        foreach ($this->subscriptionsFor($userId) as $sub) {
            $endpoint = (string)$sub->endpoint;
            // اشتراك محفوظ قبل قائمة المضيفين المسموحة لا يُرسل له
            if (!self::validSubscription(
                $endpoint, (string)$sub->p256dh, (string)$sub->auth)) {
                continue;
            }
            $jwt = $this->vapidJwt($endpoint, $keys);
            $encrypted = self::encryptPayload(
                $payload, (string)$sub->p256dh, (string)$sub->auth);
            if ($jwt === '' || $encrypted === '') {
                continue;
            }
            $jobs[] = [
                'id' => (int)$sub->id,
                'endpoint' => $endpoint,
                'body' => $encrypted,
                'headers' => [
                    'Authorization: vapid t=' . $jwt . ', k=' . $keys['public_key'],
                    'Content-Encoding: aes128gcm',
                    'Content-Type: application/octet-stream',
                    'Content-Length: ' . strlen($encrypted),
                    'TTL: 86400',
                    'Urgency: ' . ($urgency === 'high' ? 'high' : 'normal'),
                    'Topic: ' . substr(hash('sha256', $tag), 0, 32),
                ],
            ];
        }
        $sent = 0;
        foreach ($this->postAll($jobs) as $i => $code) {
            if ($code >= 200 && $code < 300) {
                $sent++;
                $this->noteSuccess($jobs[$i]['id']);
            } elseif ($code === 404 || $code === 410) {
                // اشتراك منتهٍ/ملغي من المتصفح: تنظيف فوري
                $this->deleteSubscription($jobs[$i]['id']);
            } else {
                $this->noteFailure($jobs[$i]['id']);
            }
        }
        return $sent;
    }
}
