<?php

/**
 * الأرشيف الموحّد: ملفات يدوية مرفوعة هنا (archive_items)،
 * وبقية العناصر تُقرأ من جداولها الأصلية بدون نسخ ملفاتها.
 */
class Archive
{
    private $db;
    private static bool $schemaChecked = false;

    public const CATEGORIES = ['general', 'document', 'photo', 'contract', 'invoice', 'certificate', 'other'];
    public const ENTITY_TYPES = ['general', 'asset', 'lab', 'classroom', 'warehouse', 'office', 'user'];

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTables();
    }

    public function ensureTables(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        if (session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_archive_schema_checked'] ?? 0)) < 3600) {
            return;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `archive_items` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `title` VARCHAR(190) NOT NULL DEFAULT '',
                `category` VARCHAR(32) NOT NULL DEFAULT 'general',
                `entity_type` VARCHAR(20) NOT NULL DEFAULT 'general',
                `entity_id` INT UNSIGNED NULL,
                `entity_name` VARCHAR(190) NOT NULL DEFAULT '',
                `file_path` VARCHAR(255) NOT NULL DEFAULT '',
                `original_name` VARCHAR(255) NOT NULL DEFAULT '',
                `mime` VARCHAR(120) NOT NULL DEFAULT '',
                `size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `notes` TEXT NULL,
                `created_by` INT UNSIGNED NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_archive_category` (`category`),
                KEY `idx_archive_entity` (`entity_type`, `entity_id`),
                KEY `idx_archive_created` (`created_at`),
                KEY `idx_archive_created_by` (`created_by`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_archive_schema_checked'] = time();
            }
        } catch (Throwable $e) {
            error_log('[Archive::ensureTables] ' . $e->getMessage());
        }
    }

    public static function normalizeCategory(string $c): string
    {
        $c = mb_strtolower(trim($c));
        return in_array($c, self::CATEGORIES, true) ? $c : 'general';
    }

    public static function normalizeEntityType(string $t): string
    {
        $t = mb_strtolower(trim($t));
        return in_array($t, self::ENTITY_TYPES, true) ? $t : 'general';
    }

    public function listManual(int $limit = 2000): array
    {
        try {
            $this->db->query('SELECT a.*, u.name AS creator_name FROM archive_items a
                LEFT JOIN users u ON u.id = a.created_by
                ORDER BY a.created_at DESC, a.id DESC LIMIT ' . max(1, min(5000, $limit)));
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Archive::listManual] ' . $e->getMessage());
            return [];
        }
    }

    public function getById(int $id)
    {
        if ($id <= 0) {
            return null;
        }
        try {
            $this->db->query('SELECT a.*, u.name AS creator_name FROM archive_items a
                LEFT JOIN users u ON u.id = a.created_by WHERE a.id = :id LIMIT 1');
            $this->db->bind(':id', $id);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function create(array $d): int
    {
        try {
            $this->db->query('INSERT INTO archive_items
                (title, category, entity_type, entity_id, entity_name, file_path, original_name, mime, size_bytes, notes, created_by)
                VALUES (:title, :category, :entity_type, :entity_id, :entity_name, :file_path, :original_name, :mime, :size_bytes, :notes, :created_by)');
            $this->bindItem($d, true);
            $this->db->execute();
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log('[Archive::create] ' . $e->getMessage());
            return 0;
        }
    }

    public function updateMeta(int $id, array $d): bool
    {
        try {
            $this->db->query('UPDATE archive_items SET title = :title, category = :category,
                entity_type = :entity_type, entity_id = :entity_id, entity_name = :entity_name,
                notes = :notes WHERE id = :id');
            $this->db->bind(':title', mb_substr(trim((string)($d['title'] ?? '')), 0, 190));
            $this->db->bind(':category', self::normalizeCategory((string)($d['category'] ?? '')));
            $etype = self::normalizeEntityType((string)($d['entity_type'] ?? ''));
            $eid = (int)($d['entity_id'] ?? 0);
            $this->db->bind(':entity_type', $etype);
            $this->db->bind(':entity_id', ($etype !== 'general' && $eid > 0) ? $eid : null);
            $this->db->bind(':entity_name', mb_substr(trim((string)($d['entity_name'] ?? '')), 0, 190));
            $this->db->bind(':notes', trim((string)($d['notes'] ?? '')) ?: null);
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[Archive::updateMeta] ' . $e->getMessage());
            return false;
        }
    }

    public function delete(int $id): bool
    {
        try {
            $this->db->query('DELETE FROM archive_items WHERE id = :id');
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function bindItem(array $d, bool $withFile): void
    {
        $this->db->bind(':title', mb_substr(trim((string)($d['title'] ?? '')), 0, 190));
        $this->db->bind(':category', self::normalizeCategory((string)($d['category'] ?? '')));
        $etype = self::normalizeEntityType((string)($d['entity_type'] ?? ''));
        $eid = (int)($d['entity_id'] ?? 0);
        $this->db->bind(':entity_type', $etype);
        $this->db->bind(':entity_id', ($etype !== 'general' && $eid > 0) ? $eid : null);
        $this->db->bind(':entity_name', mb_substr(trim((string)($d['entity_name'] ?? '')), 0, 190));
        if ($withFile) {
            $this->db->bind(':file_path', mb_substr(trim((string)($d['file_path'] ?? '')), 0, 255));
            $this->db->bind(':original_name', mb_substr(trim((string)($d['original_name'] ?? '')), 0, 255));
            $this->db->bind(':mime', mb_substr(trim((string)($d['mime'] ?? '')), 0, 120));
            $this->db->bind(':size_bytes', max(0, (int)($d['size_bytes'] ?? 0)));
            $cb = (int)($d['created_by'] ?? 0);
            $this->db->bind(':created_by', $cb > 0 ? $cb : null);
        }
        $this->db->bind(':notes', trim((string)($d['notes'] ?? '')) ?: null);
    }

    /** كل مرفقات البلاغات مع بيانات بلاغها (العزل يطبقه الكنترولر) */
    public function listTicketAttachments(int $limit = 2000): array
    {
        try {
            // المرفقات الداخلية ما تدخل الأرشيف أبداً
            $internalSql = '';
            try {
                $this->db->query("SHOW COLUMNS FROM `ticket_attachments` LIKE 'is_internal'");
                if ($this->db->single()) $internalSql = ' WHERE ta.is_internal = 0';
            } catch (Throwable $e) {
                $internalSql = '';
            }
            $this->db->query('SELECT ta.id, ta.ticket_id, ta.file_path, ta.original_name,
                    ta.uploaded_by, ta.created_at, u.name AS uploader_name,
                    t.subject AS ticket_subject, t.team, t.source, t.lab_id, t.classroom_id,
                    t.created_by, t.requested_for_user_id, t.assigned_to,
                    t.reporter_email, t.reporter_phone, t.beneficiary_id
                FROM ticket_attachments ta
                JOIN tickets t ON t.id = ta.ticket_id
                LEFT JOIN users u ON u.id = ta.uploaded_by' . $internalSql . '
                ORDER BY ta.created_at DESC, ta.id DESC LIMIT ' . max(1, min(5000, $limit)));
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Archive::listTicketAttachments] ' . $e->getMessage());
            return [];
        }
    }

    /** كل صور التقارير الرسمية مع موضوع تقريرها */
    public function listOfficialPhotos(int $limit = 2000): array
    {
        try {
            $this->db->query('SELECT p.id, p.report_id, p.file_path, p.caption, p.created_at,
                    r.subject AS report_subject, r.type AS report_type, r.created_by AS report_created_by
                FROM official_report_photos p
                JOIN official_reports r ON r.id = p.report_id
                ORDER BY p.created_at DESC, p.id DESC LIMIT ' . max(1, min(5000, $limit)));
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Archive::listOfficialPhotos] ' . $e->getMessage());
            return [];
        }
    }

    /** صور الموظفين الشخصية المرفوعة */
    public function listAvatars(): array
    {
        try {
            $this->db->query("SELECT id, name, avatar, created_at FROM users
                WHERE avatar IS NOT NULL AND avatar <> '' AND avatar <> 'default.png'
                ORDER BY name ASC LIMIT 1000");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}
