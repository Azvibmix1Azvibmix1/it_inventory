<?php

/**
 * النسخ الاحتياطي لقاعدة البيانات (SQL كامل: بنية + بيانات)
 * يُولَّد بـ PDO فقط وبدون أدوات خارجية، ويُكتب تدريجياً على القرص
 * حتى لا تُحمَّل قاعدة كبيرة كاملة في الذاكرة.
 */
class Backup
{
    /** مجلد النسخ: جذر المشروع (خارج public) */
    public static function dir(): string
    {
        $root = defined('APPROOT') ? dirname(APPROOT) : dirname(__DIR__, 2);
        return $root . DIRECTORY_SEPARATOR . 'backups';
    }

    /** إنشاء المجلد مع حماية من الوصول المباشر عبر الويب */
    public static function ensureDir(): string
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException('backup_dir_create_failed');
            }
        }
        $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nDeny from all\n");
        }
        $index = $dir . DIRECTORY_SEPARATOR . 'index.html';
        if (!is_file($index)) {
            @file_put_contents($index, '');
        }
        return $dir;
    }

    public static function isValidName(string $name): bool
    {
        return (bool)preg_match('/^backup_\d{8}_\d{6}\.sql$/', $name);
    }

    /** المسار الكامل لنسخة بعد التحقق من الاسم (منع تجاوز المسار) */
    public static function pathFor(string $name): ?string
    {
        $name = basename($name);
        if (!self::isValidName($name)) {
            return null;
        }
        $path = self::dir() . DIRECTORY_SEPARATOR . $name;
        return is_file($path) ? $path : null;
    }

    /** قائمة النسخ من الأحدث إلى الأقدم: [['name','size','mtime'], ...] */
    public static function listBackups(): array
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            return [];
        }
        $files = glob($dir . DIRECTORY_SEPARATOR . 'backup_*.sql') ?: [];
        $out = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (!self::isValidName($name)) {
                continue;
            }
            $out[] = [
                'name'  => $name,
                'size'  => (int)@filesize($file),
                'mtime' => (int)@filemtime($file),
            ];
        }
        usort($out, fn($a, $b) => ($b['mtime'] <=> $a['mtime']) ?: strcmp($b['name'], $a['name']));
        return $out;
    }

    /** حذف النسخ الأقدم والإبقاء على آخر $keep نسخة. يرجع عدد المحذوف */
    public static function prune(int $keep): int
    {
        $keep = max(1, $keep);
        $deleted = 0;
        foreach (array_slice(self::listBackups(), $keep) as $old) {
            $path = self::pathFor($old['name']);
            if ($path !== null && @unlink($path)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    public static function delete(string $name): bool
    {
        $path = self::pathFor($name);
        return $path !== null && @unlink($path);
    }

    /**
     * إنشاء نسخة جديدة ثم تطبيق الاحتفاظ.
     * يرجع ['name' => ..., 'size' => ...] أو يرمي استثناء عند الفشل.
     */
    public static function create(int $keep = 7): array
    {
        $dir  = self::ensureDir();
        $name = 'backup_' . date('Ymd_His') . '.sql';
        // تفادي التصادم لو أُنشئت نسختان في نفس الثانية
        $suffix = 1;
        while (is_file($dir . DIRECTORY_SEPARATOR . $name)) {
            $name = 'backup_' . date('Ymd_His', time() + $suffix) . '.sql';
            $suffix++;
        }
        $tmpPath   = $dir . DIRECTORY_SEPARATOR . $name . '.tmp';
        $finalPath = $dir . DIRECTORY_SEPARATOR . $name;

        $fh = @fopen($tmpPath, 'wb');
        if ($fh === false) {
            throw new RuntimeException('backup_file_open_failed');
        }

        try {
            self::dumpTo($fh);
            fclose($fh);
            $fh = null;
            if (!@rename($tmpPath, $finalPath)) {
                throw new RuntimeException('backup_file_rename_failed');
            }
        } catch (Throwable $e) {
            if (is_resource($fh)) {
                fclose($fh);
            }
            @unlink($tmpPath);
            throw $e;
        }

        self::prune($keep);

        return ['name' => $name, 'size' => (int)@filesize($finalPath)];
    }

    /**
     * فحص يومي خفيف: نسخة تلقائية مرة واحدة في اليوم عند أول تحميل
     * صفحة لمستخدم مسجل. لا يرمي أبداً حتى لا يكسر الصفحة.
     */
    public static function maybeAutoBackup(): void
    {
        try {
            if (empty($_SESSION['user_id'])) {
                return;
            }
            $today = date('Y-m-d');
            // ذاكرة جلسة: لا نستعلم عن الإعدادات إلا مرة واحدة في اليوم لكل جلسة
            if (($_SESSION['backup_checked_date'] ?? '') === $today) {
                return;
            }
            $_SESSION['backup_checked_date'] = $today;

            if (!class_exists('Setting')) {
                return;
            }
            $settings = (new Setting())->all();
            if (($settings['backup_auto'] ?? '1') !== '1') {
                return;
            }
            if (($settings['backup_last_date'] ?? '') === $today) {
                return;
            }

            $keep = max(1, min(30, (int)($settings['backup_keep'] ?? 7)));
            $info = self::create($keep);
            (new Setting())->setMany(['backup_last_date' => $today]);

            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'settings',
                    'action_type' => 'create',
                    'item_id'     => 0,
                    'item_name'   => 'نسخة احتياطية تلقائية',
                    'note'        => 'تم إنشاء نسخة احتياطية يومية: ' . $info['name'],
                ]);
            }
        } catch (Throwable $e) {
            error_log('[Backup::maybeAutoBackup] ' . $e->getMessage());
        }
    }

    /** كتابة تفريغ SQL كامل إلى مقبض ملف مفتوح (بثّ تدريجي) */
    private static function dumpTo($fh): void
    {
        $db  = new Database();
        $pdo = $db->getConnection();
        $dbName = defined('DB_NAME') ? (string)DB_NAME : 'it_inventory';

        $write = function (string $sql) use ($fh): void {
            if (fwrite($fh, $sql) === false) {
                throw new RuntimeException('backup_write_failed');
            }
        };

        $write("-- IT Inventory database backup\n");
        // أسماء داخل تعليقات التفريغ: شيل الأسطر الجديدة حتى ما تنكسر حدود التعليق
        $write('-- Database: ' . str_replace(["\r", "\n"], ' ', $dbName) . "\n");
        $write('-- Created: ' . date('Y-m-d H:i:s') . "\n\n");
        $write("SET NAMES utf8mb4;\n");
        $write("SET FOREIGN_KEY_CHECKS=0;\n");
        $write("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        // الجداول الأساسية والعروض منفصلة حتى تُستعاد العروض بعد الجداول
        $tables = [];
        $views  = [];
        $stmt = $pdo->query('SHOW FULL TABLES');
        foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $row) {
            if (($row[1] ?? '') === 'VIEW') {
                $views[] = (string)$row[0];
            } else {
                $tables[] = (string)$row[0];
            }
        }

        foreach ($tables as $table) {
            self::dumpTable($pdo, $write, $table);
        }

        foreach ($views as $view) {
            $row = $pdo->query('SHOW CREATE VIEW ' . self::quoteIdent($view))->fetch(PDO::FETCH_NUM);
            $createSql = (string)($row[1] ?? '');
            // إزالة DEFINER حتى تنجح الاستعادة على خادم آخر
            $createSql = preg_replace('/DEFINER=`[^`]*`@`[^`]*`\s*/i', '', $createSql) ?? $createSql;
            if ($createSql !== '') {
                $write('-- View: ' . str_replace(["\r", "\n"], ' ', $view) . "\n");
                $write('DROP VIEW IF EXISTS ' . self::quoteIdent($view) . ";\n");
                $write($createSql . ";\n\n");
            }
        }

        $write("SET FOREIGN_KEY_CHECKS=1;\n");
    }

    private static function dumpTable(PDO $pdo, callable $write, string $table): void
    {
        $quoted = self::quoteIdent($table);

        $row = $pdo->query('SHOW CREATE TABLE ' . $quoted)->fetch(PDO::FETCH_NUM);
        $createSql = (string)($row[1] ?? '');
        if ($createSql === '') {
            return;
        }

        // أنواع الأعمدة لمعالجة البيانات الثنائية كـ hex
        $columns = [];
        $binary  = [];
        $desc = $pdo->query('DESCRIBE ' . $quoted);
        foreach ($desc->fetchAll(PDO::FETCH_ASSOC) as $col) {
            $columns[] = (string)$col['Field'];
            $type = strtolower((string)$col['Type']);
            if (preg_match('/\b(blob|binary|varbinary)\b/', $type)) {
                $binary[(string)$col['Field']] = true;
            }
        }
        if (!$columns) {
            return;
        }

        $write('-- Table: ' . str_replace(["\r", "\n"], ' ', $table) . "\n");
        $write('DROP TABLE IF EXISTS ' . $quoted . ";\n");
        $write($createSql . ";\n\n");

        $colList = implode(', ', array_map(fn($c) => self::quoteIdent($c), $columns));
        $prefix  = 'INSERT INTO ' . $quoted . ' (' . $colList . ') VALUES ';

        // بثّ الصفوف بدون تحميلها كلها في الذاكرة
        $buffered = null;
        // PHP 8.5+: الثابت انتقل إلى Pdo\Mysql، والقديم يعطي تحذير إهمال
        $bufferedAttr = defined('Pdo\\Mysql::ATTR_USE_BUFFERED_QUERY')
            ? constant('Pdo\\Mysql::ATTR_USE_BUFFERED_QUERY')
            : (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY') ? PDO::MYSQL_ATTR_USE_BUFFERED_QUERY : null);
        if ($bufferedAttr !== null) {
            $buffered = $pdo->getAttribute($bufferedAttr);
            $pdo->setAttribute($bufferedAttr, false);
        }

        try {
            $stmt = $pdo->query('SELECT * FROM ' . $quoted);
            $batch = [];
            $batchBytes = 0;
            while (($r = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                $values = [];
                foreach ($columns as $col) {
                    $v = $r[$col] ?? null;
                    if ($v === null) {
                        $values[] = 'NULL';
                    } elseif (isset($binary[$col])) {
                        $values[] = $v === '' ? "''" : '0x' . bin2hex((string)$v);
                    } else {
                        $values[] = $pdo->quote((string)$v);
                    }
                }
                $tuple = '(' . implode(', ', $values) . ')';
                $batch[] = $tuple;
                $batchBytes += strlen($tuple);
                if (count($batch) >= 100 || $batchBytes >= 524288) {
                    $write($prefix . implode(",\n", $batch) . ";\n");
                    $batch = [];
                    $batchBytes = 0;
                }
            }
            $stmt->closeCursor();
            if ($batch) {
                $write($prefix . implode(",\n", $batch) . ";\n");
            }
        } finally {
            if ($buffered !== null && $bufferedAttr !== null) {
                $pdo->setAttribute($bufferedAttr, $buffered);
            }
        }

        $write("\n");
    }

    private static function quoteIdent(string $ident): string
    {
        return '`' . str_replace('`', '``', $ident) . '`';
    }
}
