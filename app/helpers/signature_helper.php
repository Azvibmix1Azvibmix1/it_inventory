<?php
// توقيع المستخدم للتقارير: صورة مرفوعة أو مرسومة، محفوظة خارج public
// وتُعرض كـ data URI داخل صفحة مصرح بها فقط (لا رابط عام قابل للتخمين).
if (!function_exists('signatureStorageDir')) {
    function signatureStorageDir(): string
    {
        $root = defined('APPROOT') ? dirname(APPROOT) : dirname(__DIR__, 2);
        return $root . '/storage/signatures/';
    }

    function signatureEnsureTable(): bool
    {
        static $done = null;
        if ($done !== null) return $done;
        try {
            $db = new Database();
            $db->query("CREATE TABLE IF NOT EXISTS `user_signatures` (
                `user_id` INT NOT NULL PRIMARY KEY,
                `file_name` VARCHAR(190) NOT NULL,
                `source` VARCHAR(20) NOT NULL DEFAULT 'upload',
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $db->execute();
            $done = true;
        } catch (Throwable $e) {
            $done = false;
        }
        return $done;
    }

    function signatureRow(int $userId): ?object
    {
        if ($userId <= 0 || !signatureEnsureTable()) return null;
        try {
            $db = new Database();
            $db->query("SELECT user_id, file_name, source, updated_at FROM user_signatures WHERE user_id = :id LIMIT 1");
            $db->bind(':id', $userId);
            $row = $db->single();
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    function signatureDataUri(int $userId): string
    {
        $row = signatureRow($userId);
        if (!$row) return '';
        $file = signatureStorageDir() . basename((string)$row->file_name);
        if (!is_file($file)) return '';
        $binary = @file_get_contents($file);
        if ($binary === false || $binary === '') return '';
        $info = @getimagesizefromstring($binary);
        $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) return '';
        return 'data:' . $mime . ';base64,' . base64_encode($binary);
    }

    function signatureHas(int $userId): bool
    {
        return signatureDataUri($userId) !== '';
    }

    // تحقق صورة توقيع: نوع فعلي وحجم وأبعاد، بدون SVG
    function signatureValidateBinary(string $binary): ?string
    {
        if ($binary === '' || strlen($binary) > 1024 * 1024) return null;
        $info = @getimagesizefromstring($binary);
        if (!is_array($info)) return null;
        $map = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        $mime = (string)($info['mime'] ?? '');
        if (!isset($map[$mime])) return null;
        if ((int)$info[0] < 20 || (int)$info[1] < 10 || (int)$info[0] > 2400 || (int)$info[1] > 1200) return null;
        return $map[$mime];
    }

    function signatureSaveBinary(int $userId, string $binary, string $source): bool
    {
        $ext = signatureValidateBinary($binary);
        if ($userId <= 0 || $ext === null || !signatureEnsureTable()) return false;
        $dir = signatureStorageDir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return false;
        if (!is_file($dir . '.htaccess')) {
            @file_put_contents($dir . '.htaccess', "Require all denied\n");
        }
        if (!is_file($dir . 'index.html')) @file_put_contents($dir . 'index.html', '');
        $old = signatureRow($userId);
        $name = 'sig_' . $userId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (@file_put_contents($dir . $name, $binary) === false) return false;
        try {
            $db = new Database();
            $db->query("INSERT INTO user_signatures (user_id, file_name, source) VALUES (:id, :f, :s)
                        ON DUPLICATE KEY UPDATE file_name = VALUES(file_name), source = VALUES(source)");
            $db->bind(':id', $userId);
            $db->bind(':f', $name);
            $db->bind(':s', in_array($source, ['upload', 'drawn'], true) ? $source : 'upload');
            $db->execute();
        } catch (Throwable $e) {
            @unlink($dir . $name);
            return false;
        }
        if ($old && basename((string)$old->file_name) !== $name) {
            @unlink($dir . basename((string)$old->file_name));
        }
        signatureLog($userId, $old ? 'signature_replace' : 'signature_upload');
        return true;
    }

    function signatureDelete(int $userId): bool
    {
        $row = signatureRow($userId);
        if (!$row) return false;
        try {
            $db = new Database();
            $db->query("DELETE FROM user_signatures WHERE user_id = :id");
            $db->bind(':id', $userId);
            $db->execute();
        } catch (Throwable $e) {
            return false;
        }
        @unlink(signatureStorageDir() . basename((string)$row->file_name));
        signatureLog($userId, 'signature_delete');
        return true;
    }

    function signatureLog(int $userId, string $action): void
    {
        try {
            if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
                require_once APPROOT . '/models/ActionLog.php';
            }
            if (class_exists('ActionLog')) {
                ActionLog::record(['module' => 'users', 'action_type' => $action, 'item_id' => $userId,
                    'item_name' => (string)($_SESSION['user_name'] ?? ''), 'note' => 'signature']);
            }
        } catch (Throwable $e) {}
    }

    // توقيع مرسوم من canvas: PNG data URI فقط
    function signatureValidateDataUri(string $dataUri): string
    {
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', trim($dataUri), $m)) return '';
        $binary = base64_decode($m[1], true);
        if ($binary === false || signatureValidateBinary($binary) !== 'png') return '';
        return 'data:image/png;base64,' . base64_encode($binary);
    }

    function signatureImgHtml(string $dataUri): string
    {
        $valid = signatureValidateDataUri($dataUri);
        if ($valid === '') {
            // صورة مرفوعة قد تكون jpg/webp
            if (preg_match('#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$#', trim($dataUri))) {
                $binary = base64_decode(substr(strstr($dataUri, ','), 1), true);
                if ($binary === false || signatureValidateBinary($binary) === null) return '';
                $valid = trim($dataUri);
            } else {
                return '';
            }
        }
        return '<img src="' . htmlspecialchars($valid, ENT_QUOTES, 'UTF-8')
            . '" alt="" style="max-height:44px;max-width:100%;object-fit:contain;vertical-align:middle">';
    }
}
