<?php

/**
 * صفحة الضحك 😂: صور العيال وتعليقاتهم وعدّاد ضحك.
 * الجدول يُنشأ تلقائياً عند أول استخدام (نفس نمط OfficialReport).
 * الصور نفسها خارج public في storage/fun/ وتُقدَّم عبر FunController::photo().
 */
class FunPhoto
{
    private $db;
    private static bool $schemaChecked = false;

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTable();
    }

    public function ensureTable(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `fun_photos` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `filename` VARCHAR(255) NOT NULL DEFAULT '',
                `caption` VARCHAR(255) NOT NULL DEFAULT '',
                `uploaded_by` INT NULL,
                `laughs` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_fun_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[FunPhoto::ensureTable] ' . $e->getMessage());
        }
    }

    /** كل الصور، الأحدث أولاً، مع اسم اللي رفعها */
    public function all(): array
    {
        try {
            $this->db->query("SELECT fp.*, u.name AS uploader_name
                              FROM fun_photos fp
                              LEFT JOIN users u ON u.id = fp.uploaded_by
                              ORDER BY fp.id DESC");
            $rows = $this->db->resultSet();
            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            error_log('[FunPhoto::all] ' . $e->getMessage());
            return [];
        }
    }

    public function find(int $id)
    {
        if ($id <= 0) {
            return null;
        }
        try {
            $this->db->query("SELECT * FROM fun_photos WHERE id = :id LIMIT 1");
            $this->db->bind(':id', $id);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            error_log('[FunPhoto::find] ' . $e->getMessage());
            return null;
        }
    }

    public function create(string $filename, string $caption, ?int $uploadedBy): int
    {
        $this->db->query("INSERT INTO fun_photos (filename, caption, uploaded_by)
                          VALUES (:filename, :caption, :uploaded_by)");
        $this->db->bind(':filename', $filename);
        $this->db->bind(':caption', $caption);
        $this->db->bind(':uploaded_by', $uploadedBy);
        $this->db->execute();
        return (int)$this->db->lastInsertId();
    }

    public function delete(int $id): bool
    {
        try {
            $this->db->query("DELETE FROM fun_photos WHERE id = :id");
            $this->db->bind(':id', $id);
            $this->db->execute();
            return $this->db->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('[FunPhoto::delete] ' . $e->getMessage());
            return false;
        }
    }

    /** يزيد أو ينقص عدّاد الضحك، وما ينزل تحت الصفر */
    public function changeLaughs(int $id, int $delta): void
    {
        try {
            if ($delta >= 0) {
                $this->db->query("UPDATE fun_photos SET laughs = laughs + 1 WHERE id = :id");
            } else {
                $this->db->query("UPDATE fun_photos SET laughs = GREATEST(laughs - 1, 0) WHERE id = :id");
            }
            $this->db->bind(':id', $id);
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[FunPhoto::changeLaughs] ' . $e->getMessage());
        }
    }
}
