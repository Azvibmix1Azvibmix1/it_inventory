<?php

/**
 * المستفيدون: اللي بلّغوا من باركود القاعة.
 * اسم ورقم واتساب/بريد بس — بدون حساب دخول وبدون أي صلاحية بالموقع.
 */
class Beneficiary
{
    private $db;
    private static bool $schemaChecked = false;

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
        try {
            $this->db->query("SHOW TABLES LIKE 'beneficiaries'");
            $existed = (bool)$this->db->single();

            $this->db->query("CREATE TABLE IF NOT EXISTS `beneficiaries` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(120) NOT NULL DEFAULT '',
                `whatsapp` VARCHAR(50) NULL,
                `email` VARCHAR(190) NULL,
                `is_blocked` TINYINT(1) NOT NULL DEFAULT 0,
                `blocked_at` DATETIME NULL,
                `last_seen_at` DATETIME NULL,
                `last_classroom_id` INT UNSIGNED NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_beneficiary_whatsapp` (`whatsapp`),
                UNIQUE KEY `uq_beneficiary_email` (`email`),
                KEY `idx_beneficiary_blocked` (`is_blocked`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            // ربط التذاكر بالمستفيد (حذفه يصفّر الربط بس، بيانات المبلّغ بالتذكرة تبقى)
            $this->db->query("SHOW TABLES LIKE 'tickets'");
            if ($this->db->single()) {
                $this->db->query("SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets'
                                    AND COLUMN_NAME = 'beneficiary_id'");
                if ((int)($this->db->single()->cnt ?? 0) === 0) {
                    $this->db->query("ALTER TABLE `tickets` ADD COLUMN `beneficiary_id` INT UNSIGNED NULL,
                                      ADD INDEX `idx_ticket_beneficiary` (`beneficiary_id`)");
                    $this->db->execute();
                }
            }

            if (!$existed) {
                $this->backfill();
            }
        } catch (Throwable $e) {
            error_log('[Beneficiary::ensureTables] ' . $e->getMessage());
        }
    }

    /**
     * ترحيل مرة وحدة عند إنشاء الجدول: من qr_reporters ومن حقول المبلّغ
     * بالتذاكر القديمة، وربط تذاكرهم. ما يتكرر عشان حذف مستفيد ما يرجّعه.
     */
    private function backfill(): void
    {
        try {
            $this->db->query("SHOW TABLES LIKE 'qr_reporters'");
            if ($this->db->single()) {
                $this->db->query("SELECT email, phone, name, channel, last_verified_at, created_at
                                  FROM qr_reporters ORDER BY id ASC");
                foreach ($this->db->resultSet() ?: [] as $r) {
                    $identity = trim((string)($r->email ?? ''));
                    $isEmail = str_contains($identity, '@');
                    $phone = trim((string)($r->phone ?? ''));
                    $this->upsert([
                        'name' => (string)($r->name ?? ''),
                        'whatsapp' => $isEmail ? $phone : $identity,
                        'email' => $isEmail ? $identity : '',
                    ], 0, false);
                }
            }
            $this->db->query("SHOW TABLES LIKE 'tickets'");
            if ($this->db->single()) {
                $this->db->query("SELECT reporter_email, reporter_phone, classroom_id, created_at
                                  FROM tickets
                                  WHERE (reporter_email IS NOT NULL AND reporter_email <> '')
                                     OR (reporter_phone IS NOT NULL AND reporter_phone <> '')
                                  ORDER BY created_at ASC");
                foreach ($this->db->resultSet() ?: [] as $t) {
                    $email = trim((string)($t->reporter_email ?? ''));
                    $phone = trim((string)($t->reporter_phone ?? ''));
                    // بعض البلاغات القديمة حطت الرقم بحقل البريد
                    if ($email !== '' && !str_contains($email, '@') && $phone === '') {
                        $phone = $email;
                        $email = '';
                    }
                    $b = $this->upsert([
                        'whatsapp' => $phone,
                        'email' => $email,
                    ], (int)($t->classroom_id ?? 0), false);
                    if ($b) {
                        $this->linkTickets((int)$b->id, $email, $phone);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[Beneficiary::backfill] ' . $e->getMessage());
        }
    }

    /** ربط تذاكر قديمة بنفس البريد/الرقم بهذا المستفيد (إن ما كانت مربوطة) */
    public function linkTickets(int $beneficiaryId, string $email, string $whatsapp): void
    {
        if ($beneficiaryId <= 0 || ($email === '' && $whatsapp === '')) {
            return;
        }
        try {
            $this->db->query("UPDATE tickets SET beneficiary_id = :bid
                              WHERE beneficiary_id IS NULL
                                AND ((:email <> '' AND reporter_email = :email2)
                                  OR (:phone <> '' AND reporter_phone = :phone2))");
            $this->db->bind(':bid', $beneficiaryId);
            $this->db->bind(':email', $email);
            $this->db->bind(':email2', $email);
            $this->db->bind(':phone', $whatsapp);
            $this->db->bind(':phone2', $whatsapp);
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[Beneficiary::linkTickets] ' . $e->getMessage());
        }
    }

    public function findByIdentity(string $whatsapp, string $email)
    {
        // البريد أولاً إن وُجد (هوية متحقق منها)، ثم رقم الواتساب
        try {
            if ($email !== '') {
                $this->db->query("SELECT * FROM beneficiaries WHERE email = :e LIMIT 1");
                $this->db->bind(':e', $email);
                $row = $this->db->single();
                if ($row) {
                    return $row;
                }
            }
            if ($whatsapp !== '') {
                $this->db->query("SELECT * FROM beneficiaries WHERE whatsapp = :w LIMIT 1");
                $this->db->bind(':w', $whatsapp);
                return $this->db->single() ?: null;
            }
        } catch (Throwable $e) {
            error_log('[Beneficiary::findByIdentity] ' . $e->getMessage());
        }
        return null;
    }

    public function isBlocked(string $whatsapp, string $email): bool
    {
        $b = $this->findByIdentity($whatsapp, $email);
        return $b !== null && (int)($b->is_blocked ?? 0) === 1;
    }

    /**
     * إنشاء/تحديث مستفيد برقم الواتساب أو البريد.
     * الاسم الجديد يحدّث القديم إن انكتب، وآخر ظهور/قاعة يتحدثان عند الدخول.
     */
    public function upsert(array $data, int $classroomId = 0, bool $touchSeen = true)
    {
        $name = mb_substr(trim((string)($data['name'] ?? '')), 0, 120);
        $whatsapp = trim((string)($data['whatsapp'] ?? ''));
        $email = mb_strtolower(trim((string)($data['email'] ?? '')));
        if ($whatsapp === '' && $email === '') {
            return null;
        }
        try {
            $existing = $this->findByIdentity($whatsapp, $email);
            if ($existing) {
                // لا نسرق رقم/بريد مستفيد ثاني: نضيف الناقص بس إن كان فاضيًا عندنا
                $newWhatsapp = $whatsapp !== '' && empty($existing->whatsapp) ? $whatsapp : null;
                $newEmail = $email !== '' && empty($existing->email) ? $email : null;
                if ($newWhatsapp !== null || $newEmail !== null) {
                    $other = $this->findByIdentity((string)$newWhatsapp, (string)$newEmail);
                    if ($other && (int)$other->id !== (int)$existing->id) {
                        $newWhatsapp = null;
                        $newEmail = null;
                    }
                }
                $this->db->query("UPDATE beneficiaries SET
                                    name = IF(:name <> '', :name2, name),
                                    whatsapp = COALESCE(whatsapp, :whatsapp),
                                    email = COALESCE(email, :email),
                                    last_seen_at = IF(:touch = 1, NOW(), last_seen_at),
                                    last_classroom_id = IF(:cid > 0, :cid2, last_classroom_id)
                                  WHERE id = :id");
                $this->db->bind(':name', $name);
                $this->db->bind(':name2', $name);
                $this->db->bind(':whatsapp', $newWhatsapp);
                $this->db->bind(':email', $newEmail);
                $this->db->bind(':touch', $touchSeen ? 1 : 0);
                $this->db->bind(':cid', $classroomId);
                $this->db->bind(':cid2', $classroomId);
                $this->db->bind(':id', (int)$existing->id);
                $this->db->execute();
                return $this->getById((int)$existing->id);
            }

            $this->db->query("INSERT INTO beneficiaries
                                (name, whatsapp, email, last_seen_at, last_classroom_id)
                              VALUES (:name, :whatsapp, :email,
                                      IF(:touch = 1, NOW(), NULL),
                                      IF(:cid > 0, :cid2, NULL))");
            $this->db->bind(':name', $name);
            $this->db->bind(':whatsapp', $whatsapp !== '' ? $whatsapp : null);
            $this->db->bind(':email', $email !== '' ? $email : null);
            $this->db->bind(':touch', $touchSeen ? 1 : 0);
            $this->db->bind(':cid', $classroomId);
            $this->db->bind(':cid2', $classroomId);
            if (!$this->db->execute()) {
                return null;
            }
            return $this->getById((int)$this->db->lastInsertId());
        } catch (Throwable $e) {
            error_log('[Beneficiary::upsert] ' . $e->getMessage());
            // سباق إدخال متزامن: ارجع الموجود
            return $this->findByIdentity($whatsapp, $email);
        }
    }

    /** دخول من الباركود: يرجع المستفيد، أو null إن كان محظورًا */
    public function enterFromQr(string $whatsapp, string $email, string $name, int $classroomId)
    {
        if ($this->isBlocked($whatsapp, $email)) {
            return null;
        }
        $b = $this->upsert([
            'name' => $name,
            'whatsapp' => $whatsapp,
            'email' => $email,
        ], $classroomId, true);
        if ($b) {
            $this->linkTickets((int)$b->id, $email, $whatsapp);
        }
        return $b;
    }

    public function getById(int $id)
    {
        try {
            $this->db->query("SELECT * FROM beneficiaries WHERE id = :id LIMIT 1");
            $this->db->bind(':id', $id);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** القائمة مع عدد البلاغات وآخر بلاغ وآخر قاعة */
    public function getAll(string $search = '', int $onlyId = 0): array
    {
        try {
            $where = '';
            if ($onlyId > 0) {
                $where = 'WHERE b.id = :only_id';
            } elseif ($search !== '') {
                $where = "WHERE b.name LIKE :q OR b.whatsapp LIKE :q2 OR b.email LIKE :q3";
            }
            $this->db->query("SELECT b.*,
                                     COUNT(t.id) AS tickets_count,
                                     MAX(t.created_at) AS last_ticket_at,
                                     cr.name AS last_classroom_name,
                                     cr.building AS last_classroom_building,
                                     cr.campus AS last_classroom_campus
                              FROM beneficiaries b
                              LEFT JOIN tickets t ON t.beneficiary_id = b.id
                              LEFT JOIN classrooms cr ON cr.id = b.last_classroom_id
                              $where
                              GROUP BY b.id
                              ORDER BY b.is_blocked ASC,
                                       COALESCE(MAX(t.created_at), b.last_seen_at, b.created_at) DESC");
            if ($onlyId > 0) {
                $this->db->bind(':only_id', $onlyId);
            } elseif ($search !== '') {
                $like = Database::likeContains($search);
                $this->db->bind(':q', $like);
                $this->db->bind(':q2', $like);
                $this->db->bind(':q3', $like);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Beneficiary::getAll] ' . $e->getMessage());
            return [];
        }
    }

    public function getWithStats(int $id)
    {
        $rows = $this->getAll('', $id);
        return $rows[0] ?? null;
    }

    public function ticketsFor(int $id, int $limit = 100): array
    {
        try {
            $this->db->query("SELECT t.id, t.ticket_no, t.subject, t.status, t.priority,
                                     t.created_at, t.reporter_email, t.reporter_phone,
                                     cr.name AS classroom_name, cr.building, cr.campus
                              FROM tickets t
                              LEFT JOIN classrooms cr ON cr.id = t.classroom_id
                              WHERE t.beneficiary_id = :id
                              ORDER BY t.created_at DESC LIMIT :limit");
            $this->db->bind(':id', $id);
            $this->db->bind(':limit', max(1, min(200, $limit)));
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Beneficiary::ticketsFor] ' . $e->getMessage());
            return [];
        }
    }

    public function updateName(int $id, string $name): bool
    {
        try {
            $this->db->query("UPDATE beneficiaries SET name = :name WHERE id = :id");
            $this->db->bind(':name', mb_substr(trim($name), 0, 120));
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    public function setBlocked(int $id, bool $blocked): bool
    {
        try {
            $this->db->query("UPDATE beneficiaries
                              SET is_blocked = :blocked,
                                  blocked_at = IF(:blocked2 = 1, NOW(), NULL)
                              WHERE id = :id");
            $this->db->bind(':blocked', $blocked ? 1 : 0);
            $this->db->bind(':blocked2', $blocked ? 1 : 0);
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** حذف المستفيد: بلاغاته تبقى، وينفك ربطها به بس */
    public function delete(int $id): bool
    {
        try {
            $this->db->query("UPDATE tickets SET beneficiary_id = NULL WHERE beneficiary_id = :id");
            $this->db->bind(':id', $id);
            $this->db->execute();
            $this->db->query("DELETE FROM beneficiaries WHERE id = :id");
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[Beneficiary::delete] ' . $e->getMessage());
            return false;
        }
    }
}
