<?php

class User
{
    private $db;

    public function __construct()
    {
        $this->db = new Database;
    }

    /**
     * التحقق من تكرار اسم المستخدم بدون حساسية لحالة الأحرف
     * (نفس مقارنة الدخول باليوزر)، مع استثناء حساب عند التعديل
     * عشان بقاء اليوزر مثل ما هو ما يعتبر تكراراً مع نفسه.
     * يشمل طلبات التسجيل المعلقة، فاليوزر المحجوز بطلب ما ينأخذ.
     */
    public function usernameExists(string $username, int $excludeId = 0): bool
    {
        $username = trim($username);
        if ($username === '') {
            return false;
        }
        $this->db->query(
            "SELECT id FROM users
             WHERE LOWER(TRIM(COALESCE(username, ''))) = :username
               AND id <> :exclude_id
             LIMIT 1"
        );
        $this->db->bind(':username', mb_strtolower($username, 'UTF-8'));
        $this->db->bind(':exclude_id', $excludeId);
        $this->db->single();
        return $this->db->rowCount() > 0;
    }

    public function usernameExistsForOtherUser($username, $excludeId): bool
    {
        return $this->usernameExists((string)$username, (int)$excludeId);
    }

    // إنشاء مستخدم (يدعم النشط = 1 أو طلب بانتظار الموافقة = 2)
    public function register($data)
    {
        $usernameProvided = isset($data['username']) && trim((string)$data['username']) !== '';
        if ($usernameProvided) {
            $data['username'] = trim((string)$data['username']);
        } else {
            $email = trim((string)($data['email'] ?? ''));
            $base  = $email !== '' ? (strstr($email, '@', true) ?: '') : '';
            $base  = preg_replace('/[^a-zA-Z0-9._-]/', '', (string)$base);
            $data['username'] = $base ?: ('user_' . time());
        }

        if ($this->usernameExists($data['username'])) {
            if ($usernameProvided) {
                // يوزر مكتوب صراحة ومأخوذ: نرفض بدل ما نضيف لاحقة
                // بصمت، وإلا حاول صاحبه يدخل باليوزر اللي كتبه وفشل.
                // المتحكم يتحقق قبلها ويعرض رسالة واضحة على الحقل،
                // وهذا حد النموذج لأي مسار/سباق ثاني.
                return false;
            }
            // اليوزر المتولد تلقائياً (ما كتبه أحد) يبقى على سلوكه:
            // لاحقة عشوائية لين نلقى صيغة فاضية.
            $baseUser = $data['username'];
            $unique = false;
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $candidate = $baseUser . '_' . random_int(100, 999);
                if (!$this->usernameExists($candidate)) {
                    $data['username'] = $candidate;
                    $unique = true;
                    break;
                }
            }
            if (!$unique) {
                return false;
            }
        }

        $isActive = isset($data['is_active']) ? (int)$data['is_active'] : 1;

        // حد النموذج: مدير غير صالح (محاضر/موقف/غير موجود) ما ينحفظ
        // حتى لو وصل من مسار ما تحقق بنفسه؛ يصير بدون مدير.
        if (!empty($data['manager_id'])
            && !$this->isValidDirectManager(0, (int)$data['manager_id'])) {
            $data['manager_id'] = null;
        }

        $this->db->query('
            INSERT INTO users (username, name, email, password, role, manager_id, is_active)
            VALUES (:username, :name, :email, :password, :role, :manager_id, :is_active)
        ');
        $this->db->bind(':username', $data['username']);
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':email', $data['email']);
        $this->db->bind(':password', $data['password']);
        $this->db->bind(':role', $data['role'] ?? 'user');
        $this->db->bind(':manager_id', $data['manager_id'] ?? null);
        $this->db->bind(':is_active', $isActive);

        return $this->db->execute();
    }

    // تسجيل طلب حساب جديد (بانتظار موافقة السوبر أدمن)
    public function registerPending($data)
    {
        $data['role']       = 'user';
        $data['manager_id'] = null;
        $data['is_active']  = 2; // 2 = بانتظار الموافقة
        return $this->register($data);
    }

    /**
     * مرشحو الدخول لمعرّف واحد: لو فيه @ نفضّل الإيميل المطابق،
     * ولو ما فيه نفضّل اليوزر. الرجوع للعمود الثاني يصير بس إذا
     * الأول ما له أي حساب، فلو المعرّف إيميل موظف ويوزر موظف ثاني
     * ما يدخل الثاني بكلمة مروره. المقارنة بدون حساسية لحالة الأحرف.
     */
    private function findLoginCandidates(string $identifier): array
    {
        $identifier = trim($identifier);
        if ($identifier === '') return [];
        $columns = str_contains($identifier, '@')
            ? ['email', 'username']
            : ['username', 'email'];
        $needle = mb_strtolower($identifier, 'UTF-8');
        foreach ($columns as $column) {
            $this->db->query(
                "SELECT * FROM users
                 WHERE LOWER(TRIM(COALESCE({$column}, ''))) = :identifier
                 ORDER BY id ASC LIMIT 5"
            );
            $this->db->bind(':identifier', $needle);
            $rows = $this->db->resultSet() ?: [];
            if ($rows) return $rows;
        }
        return [];
    }

    /**
     * مفتاح قفل محاولات الدخول: إيميل الحساب نفسه لو المعرّف معروف،
     * عشان التبديل بين اليوزر والإيميل ما يصفّر عدّاد القفل ولا
     * يضاعف المحاولات. المعرّف غير المعروف يبقى مثل ما انكتب.
     */
    public function loginLockoutKey(string $identifier): string
    {
        $identifier = trim($identifier);
        try {
            $candidates = $this->findLoginCandidates($identifier);
            $email = trim((string)($candidates[0]->email ?? ''));
            if ($email !== '') {
                return mb_strtolower($email, 'UTF-8');
            }
        } catch (Throwable $e) {
            error_log('[User::loginLockoutKey] ' . $e->getMessage());
        }
        return mb_strtolower($identifier, 'UTF-8');
    }

    // تسجيل الدخول باليوزر أو الإيميل
    public function login($identifier, $password)
    {
        $candidates = $this->findLoginCandidates((string)$identifier);

        if (!$candidates) {
            // تحقق وهمي بنفس كلفة bcrypt عشان زمن الرد ما يفضح
            // هل اليوزر/الإيميل مسجل أو لا (النتيجة تُهمل دائماً)
            password_verify((string)$password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30qvAtA.ztMG');
            return false;
        }

        $matchedStatus = null;
        foreach ($candidates as $row) {
            // كلمة المرور أولاً، وبعدها حالة الحساب: قبل كذا كان الحساب
            // المعلق/الموقف ينكشف لأي أحد يعرف المعرّف بدون كلمة مرور
            $stored = (string)($row->password ?? '');
            $isHash = $stored !== '' && password_get_info($stored)['algo'] !== null;
            $passwordOk = $isHash
                ? password_verify((string)$password, $stored)
                : ($stored !== '' && hash_equals($stored, (string)$password));
            if (!$passwordOk) continue;

            // ترقية التجزئة عند الحاجة: قيمة قديمة نصية أو خوارزمية/كلفة
            // أقدم من PASSWORD_DEFAULT الحالي تنعاد تجزئتها بصمت بعد نجاح
            // التحقق، فما يبقى نص صريح ولا تجزئة ضعيفة بالجدول
            if (!$isHash || password_needs_rehash($stored, PASSWORD_DEFAULT)) {
                try {
                    $this->db->query('UPDATE users SET password = :password WHERE id = :id');
                    $this->db->bind(':password', password_hash((string)$password, PASSWORD_DEFAULT));
                    $this->db->bind(':id', (int)$row->id);
                    $this->db->execute();
                } catch (Throwable $e) {
                    error_log('[User::login rehash] ' . $e->getMessage());
                }
            }

            $active = isset($row->is_active) ? (int)$row->is_active : 1;
            if ($active === 1) return $row;
            // يوزر مكرر قديماً: حساب نشط بنفس كلمة المرور يتقدم على
            // معلّق/موقّف، فما نرجع الحالة إلا بعد فحص باقي المرشحين
            $matchedStatus ??= ($active === 2 ? 'pending' : 'inactive');
        }

        return $matchedStatus ?? false;
    }

    // جلب طلبات التسجيل المعلقة
    public function getPendingUsers()
    {
        $this->db->query('
            SELECT id, username, name, email, role, created_at, is_active
            FROM users
            WHERE is_active = 2
            ORDER BY id DESC
        ');
        return $this->db->resultSet();
    }

    // عدد الطلبات المعلقة
    public function countPendingUsers(): int
    {
        $this->db->query('SELECT COUNT(*) AS total FROM users WHERE is_active = 2');
        $res = $this->db->single();
        return (int)($res->total ?? 0);
    }

    // قبول طلب التسجيل وتحديد الصلاحية
    public function approveUser(int $id, string $role): bool
    {
        $allowed = ['user', 'manager', 'labs_manager', 'classrooms_manager', 'warehouses_offices_manager', 'lecturer'];
        if (!in_array($role, $allowed, true)) {
            $role = 'user';
        }

        $this->db->query('
            UPDATE users
            SET is_active = 1, role = :role
            WHERE id = :id AND is_active = 2
        ');
        $this->db->bind(':role', $role);
        $this->db->bind(':id', $id);
        $ok = (bool)$this->db->execute();
        if ($ok && $role === 'lecturer') {
            $this->detachLecturerAsManager($id);
        }
        return $ok;
    }

    // رفض طلب التسجيل (حذف الطلب المعلق)
    public function rejectPendingUser(int $id): bool
    {
        $this->db->query('DELETE FROM users WHERE id = :id AND is_active = 2');
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    public function getUserByEmail($email)
    {
        $this->db->query('SELECT * FROM users WHERE email = :email LIMIT 1');
        $this->db->bind(':email', $email);
        return $this->db->single();
    }

    public function findUserByEmail($email): bool
    {
        return (bool)$this->getUserByEmail($email);
    }

    public function getUserById($id)
    {
        $this->db->query('SELECT * FROM users WHERE id = :id LIMIT 1');
        $this->db->bind(':id', (int)$id);
        return $this->db->single();
    }

    public function getRoleById($id)
    {
        $this->db->query('SELECT role FROM users WHERE id = :id LIMIT 1');
        $this->db->bind(':id', (int)$id);
        $row = $this->db->single();
        return $row->role ?? 'user';
    }

    /** مرشحو المدير المباشر: حسابات نشطة ومو محاضرين، بدون الموظف نفسه */
    public function getManagerOptions(int $excludeId = 0): array
    {
        try {
            $this->db->query("SELECT id, name, username, role FROM users
                              WHERE COALESCE(is_active, 1) = 1 AND id <> :exclude
                                AND LOWER(TRIM(COALESCE(role, ''))) <> 'lecturer'
                              ORDER BY name ASC, id ASC");
            $this->db->bind(':exclude', $excludeId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * فحص المدير المباشر: موجود ونشط ومو محاضر (المحاضر بلاغاته
     * وحجوزاته لنفسه بس، فما يتصعّد له بلاغ موظف ثاني)، مو الموظف
     * نفسه، وما يصنع دورة (المدير ما يكون تابعاً للموظف بأي مستوى).
     * null = بدون مدير. $userId صفر عند الإنشاء (ما فيه دورة ممكنة بعد).
     */
    public function isValidDirectManager(int $userId, ?int $managerId): bool
    {
        if ($managerId === null || $managerId <= 0) {
            return true;
        }
        if ($userId > 0 && $managerId === $userId) {
            return false;
        }
        try {
            $seen = [];
            $cur = $managerId;
            while ($cur > 0) {
                if (isset($seen[$cur])) {
                    return false; // دورة موجودة أصلاً بالسلسلة
                }
                $seen[$cur] = true;
                if ($userId > 0 && $cur === $userId) {
                    return false;
                }
                $this->db->query('SELECT manager_id, is_active, role FROM users WHERE id = :id LIMIT 1');
                $this->db->bind(':id', $cur);
                $row = $this->db->single();
                if (!$row) {
                    return false;
                }
                if ($cur === $managerId
                    && ((int)($row->is_active ?? 1) !== 1
                        || mb_strtolower(trim((string)($row->role ?? ''))) === 'lecturer')) {
                    return false;
                }
                $cur = (int)($row->manager_id ?? 0);
            }
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** أعمدة تصعيد المدير موجودة بجدول البلاغات؟ (تنشأ من نموذج البلاغات) */
    private function ticketsHaveManagerEscalation(): bool
    {
        try {
            $this->db->query("SHOW COLUMNS FROM `tickets`");
            $cols = array_map(
                fn($c) => is_object($c) ? (string)$c->Field : (string)($c['Field'] ?? ''),
                $this->db->resultSet() ?: []);
            return in_array('manager_escalated_to', $cols, true)
                && in_array('manager_escalated_at', $cols, true);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * تصعيدات بلاغات هذا الموظف لمدير ما عاد مديره: صفّرها عشان
     * المدير القديم يفقدها على طول، ومسح التصعيد يعيدها للجديد
     * إن البلاغ لسه متأخراً. تصعيد للمدير الحالي نفسه يبقى.
     */
    private function clearStaleManagerEscalations(int $assigneeId, ?int $keepManagerId): void
    {
        if ($assigneeId <= 0) {
            return;
        }
        try {
            if ($this->ticketsHaveManagerEscalation()) {
                $keepSql = $keepManagerId !== null && $keepManagerId > 0
                    ? ' AND manager_escalated_to <> :keep' : '';
                $this->db->query("UPDATE tickets
                                  SET manager_escalated_to = NULL, manager_escalated_at = NULL
                                  WHERE assigned_to = :uid
                                    AND manager_escalated_to IS NOT NULL{$keepSql}");
                $this->db->bind(':uid', $assigneeId);
                if ($keepSql !== '') {
                    $this->db->bind(':keep', $keepManagerId);
                }
                $this->db->execute();
            }
            // طلب اعتماد إغلاق عند المدير القديم يُلغى أيضاً؛
            // المسؤول يطلب الاعتماد من مديره الحالي عند الإغلاق
            try {
                $this->db->query("SHOW COLUMNS FROM `tickets` LIKE 'closure_approval_manager_id'");
                if ($this->db->single()) {
                    $keepClosureSql = $keepManagerId !== null && $keepManagerId > 0
                        ? ' AND closure_approval_manager_id <> :keep_closure' : '';
                    $this->db->query("UPDATE tickets
                                      SET closure_approval_manager_id = NULL,
                                          closure_requested_by = NULL,
                                          closure_requested_at = NULL,
                                          closure_target_status = NULL
                                      WHERE assigned_to = :uid_closure
                                        AND closure_approval_manager_id IS NOT NULL{$keepClosureSql}");
                    $this->db->bind(':uid_closure', $assigneeId);
                    if ($keepClosureSql !== '') {
                        $this->db->bind(':keep_closure', $keepManagerId);
                    }
                    $this->db->execute();
                }
            } catch (Throwable $ignored) {
            }
            // طلبات الاستخدام المعلّقة عند المدير القديم تنتقل للجديد
            // أو لمرحلة مسؤول القسم، ما تعلق عنده
            $this->movePendingBookingApprovalsForSubject($assigneeId, $keepManagerId);
        } catch (Throwable $e) {
            error_log('[User::clearStaleManagerEscalations] ' . $e->getMessage());
        }
    }


    /** أعمدة اعتماد المدير المباشر موجودة بجدول طلبات الاستخدام؟ */
    private function bookingsHaveDirectApproval(): bool
    {
        try {
            $this->db->query("SHOW COLUMNS FROM `bookings`");
            $cols = array_map(
                fn($c) => is_object($c) ? (string)$c->Field : (string)($c['Field'] ?? ''),
                $this->db->resultSet() ?: []);
            return in_array('approval_stage', $cols, true)
                && in_array('direct_manager_id', $cols, true)
                && in_array('direct_manager_name', $cols, true);
        } catch (Throwable $e) {
            return false;
        }
    }

    /** هل يقدر هذا المدير يقرر طلبات الاستخدام فعلاً؟ */
    private function managerCanDecideBookings($manager): bool
    {
        if (!$manager || (int)($manager->is_active ?? 1) !== 1) {
            return false;
        }
        $role = mb_strtolower(trim((string)($manager->role ?? '')));
        if ($role === 'lecturer') {
            return false;
        }
        if (in_array($role, ['super_admin', 'superadmin'], true)) {
            return true;
        }
        try {
            if (!class_exists('RolePermission') && defined('APPROOT')
                && is_file(APPROOT . '/models/RolePermission.php')) {
                require_once APPROOT . '/models/RolePermission.php';
            }
            return class_exists('RolePermission')
                && (new RolePermission())->userCan(
                    (int)$manager->id,
                    RolePermission::normalizeRoleSlug($role),
                    'bookings.approve');
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * طلبات استخدام معلّقة بمرحلة المدير المباشر لصاحبها هذا الموظف:
     * تنتقل لمديره الجديد إن كان يقدر يقرر، وإلا تنزل لمرحلة مسؤول
     * القسم، بدل ما تعلق عند مدير ما عاد مديره ولا يقدر يقررها.
     */
    private function movePendingBookingApprovalsForSubject(int $subjectId, ?int $newManagerId): void
    {
        if ($subjectId <= 0) {
            return;
        }
        try {
            if (!$this->bookingsHaveDirectApproval()) {
                return;
            }
            $subjectSql = "(booked_by_user_id = :uid
                OR (COALESCE(booked_by_user_id, 0) = 0 AND created_by = :uid2))";
            $manager = ($newManagerId !== null && $newManagerId > 0
                && $newManagerId !== $subjectId)
                ? $this->getUserById($newManagerId) : null;
            if ($manager && $this->managerCanDecideBookings($manager)) {
                $this->db->query("UPDATE bookings
                                  SET direct_manager_id = :mid,
                                      direct_manager_name = :mname
                                  WHERE status = 'pending'
                                    AND approval_stage = 'direct_manager'
                                    AND COALESCE(direct_manager_id, 0) <> :mid2
                                    AND {$subjectSql}");
                $this->db->bind(':mid', (int)$manager->id);
                $this->db->bind(':mid2', (int)$manager->id);
                $this->db->bind(':mname', mb_substr(trim((string)(
                    $manager->name ?? $manager->username ?? '')), 0, 190));
            } else {
                $this->db->query("UPDATE bookings
                                  SET approval_stage = 'section',
                                      direct_manager_id = NULL,
                                      direct_manager_name = ''
                                  WHERE status = 'pending'
                                    AND approval_stage = 'direct_manager'
                                    AND {$subjectSql}");
            }
            $this->db->bind(':uid', $subjectId);
            $this->db->bind(':uid2', $subjectId);
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[User::movePendingBookingApprovalsForSubject] ' . $e->getMessage());
        }
    }

    /**
     * طلبات معلّقة عند هذا المدير وهو ما عاد يقدر يقرر (صار محاضراً
     * أو تعطّل حسابه): تنزل لمرحلة مسؤول القسم بدل التعليق عنده.
     */
    private function movePendingBookingApprovalsFromManager(int $managerId): void
    {
        if ($managerId <= 0) {
            return;
        }
        try {
            if (!$this->bookingsHaveDirectApproval()) {
                return;
            }
            $this->db->query("UPDATE bookings
                              SET approval_stage = 'section',
                                  direct_manager_id = NULL,
                                  direct_manager_name = ''
                              WHERE status = 'pending'
                                AND approval_stage = 'direct_manager'
                                AND direct_manager_id = :mid");
            $this->db->bind(':mid', $managerId);
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[User::movePendingBookingApprovalsFromManager] ' . $e->getMessage());
        }
    }

    /**
     * صار محاضراً: المحاضر ما يكون مديراً مباشراً لأحد، ففكّ
     * تابعيه عنه وصفّر أي تصعيد واصل له، بدل ما يبقى عالقاً عنده.
     */
    private function detachLecturerAsManager(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }
        try {
            $this->db->query('UPDATE users SET manager_id = NULL WHERE manager_id = :id');
            $this->db->bind(':id', $userId);
            $this->db->execute();
            if ($this->ticketsHaveManagerEscalation()) {
                $this->db->query("UPDATE tickets
                                  SET manager_escalated_to = NULL, manager_escalated_at = NULL
                                  WHERE manager_escalated_to = :id");
                $this->db->bind(':id', $userId);
                $this->db->execute();
            }
            try {
                $this->db->query("SHOW COLUMNS FROM `tickets` LIKE 'closure_approval_manager_id'");
                if ($this->db->single()) {
                    $this->db->query("UPDATE tickets
                                      SET closure_approval_manager_id = NULL,
                                          closure_requested_by = NULL,
                                          closure_requested_at = NULL,
                                          closure_target_status = NULL
                                      WHERE closure_approval_manager_id = :id");
                    $this->db->bind(':id', $userId);
                    $this->db->execute();
                }
            } catch (Throwable $ignored) {
            }
            $this->movePendingBookingApprovalsFromManager($userId);
        } catch (Throwable $e) {
            error_log('[User::detachLecturerAsManager] ' . $e->getMessage());
        }
    }

    public function update($data)
    {
        $userId = (int)($data['id'] ?? 0);
        $old = $userId > 0 ? $this->getUserById($userId) : null;
        // حد النموذج: يوزر مأخوذ من حساب ثاني ما ينحفظ من أي مسار
        // (المتحكم يتحقق قبلها ويعرض رسالة واضحة على الحقل).
        if (trim((string)($data['username'] ?? '')) !== ''
            && $this->usernameExists((string)$data['username'], $userId)) {
            return false;
        }
        // حد النموذج مثل الإنشاء: مدير غير صالح ما ينحفظ من أي مسار
        if (array_key_exists('manager_id', $data) && !empty($data['manager_id'])
            && !$this->isValidDirectManager($userId, (int)$data['manager_id'])) {
            $data['manager_id'] = null;
        }
        $managerSql = array_key_exists('manager_id', $data) ? ', manager_id = :manager_id' : '';
        if (!empty($data['password'])) {
            $this->db->query("
                UPDATE users
                SET username = :username, name = :name, email = :email, password = :password, role = :role{$managerSql}
                WHERE id = :id
            ");
            $this->db->bind(':password', $data['password']);
        } else {
            $this->db->query("
                UPDATE users
                SET username = :username, name = :name, email = :email, role = :role{$managerSql}
                WHERE id = :id
            ");
        }
        if (array_key_exists('manager_id', $data)) {
            $this->db->bind(':manager_id', !empty($data['manager_id']) ? (int)$data['manager_id'] : null);
        }

        $this->db->bind(':id', (int)$data['id']);
        $this->db->bind(':username', $data['username']);
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':email', $data['email']);
        $this->db->bind(':role', $data['role']);

        $ok = (bool)$this->db->execute();
        if ($ok && $userId > 0) {
            // تغيّر مديره: تصعيداته عند المدير القديم تنفك على طول
            if (array_key_exists('manager_id', $data)) {
                $newManagerId = !empty($data['manager_id']) ? (int)$data['manager_id'] : null;
                $oldManagerId = !empty($old->manager_id) ? (int)$old->manager_id : null;
                if ($newManagerId !== $oldManagerId) {
                    $this->clearStaleManagerEscalations($userId, $newManagerId);
                }
            }
            // صار (أو لسه) محاضراً وله تابعون قدامى: فكّهم عنه
            if (mb_strtolower(trim((string)($data['role'] ?? ''))) === 'lecturer') {
                $this->detachLecturerAsManager($userId);
            }
        }
        return $ok;
    }

    public function setActive($id, $active)
    {
        // طلبات التسجيل المعلقة (2) لا تُمس من هنا: تفعيلها بقبول الطلب فقط
        $this->db->query('UPDATE users SET is_active = :active WHERE id = :id AND COALESCE(is_active, 1) IN (0, 1)');
        $this->db->bind(':active', (int)$active);
        $this->db->bind(':id', (int)$id);
        $ok = (bool)$this->db->execute();
        if ($ok && (int)$active === 0) {
            // مدير تعطّل حسابه: طلبات مرؤوسيه المعلّقة عنده تنزل
            // لمرحلة مسؤول القسم بدل ما تعلق بلا قرار
            $this->movePendingBookingApprovalsFromManager((int)$id);
        }
        return $ok;
    }

    // إعادة تعيين كلمة المرور فقط (القيمة الواردة مجزأة مسبقاً)
    public function resetPassword($id, string $passwordHash): bool
    {
        $this->db->query('UPDATE users SET password = :password WHERE id = :id');
        $this->db->bind(':password', $passwordHash);
        $this->db->bind(':id', (int)$id);
        return (bool)$this->db->execute();
    }

    // تغيير الدور فقط؛ الاستثناءات الفردية في user_permissions تبقى كما هي
    public function updateRole($id, string $role): bool
    {
        $this->db->query('UPDATE users SET role = :role WHERE id = :id');
        $this->db->bind(':role', $role);
        $this->db->bind(':id', (int)$id);
        $ok = (bool)$this->db->execute();
        if ($ok && mb_strtolower(trim($role)) === 'lecturer') {
            $this->detachLecturerAsManager((int)$id);
        }
        return $ok;
    }

    public function delete($id)
    {
        $this->db->query('DELETE FROM users WHERE id = :id');
        $this->db->bind(':id', (int)$id);
        return $this->db->execute();
    }

    public function getUserCount()
    {
        $this->db->query('SELECT COUNT(*) AS total FROM users WHERE is_active <> 2');
        $result = $this->db->single();
        return (int)($result->total ?? 0);
    }

    public function getUsers()
    {
        $this->db->query('
            SELECT id, username, name, email, role, manager_id, created_at, is_active
            FROM users
            WHERE is_active <> 2
            ORDER BY id DESC
        ');
        return $this->db->resultSet();
    }

    public function getUsersByManager($manager_id)
    {
        $this->db->query('
            SELECT id, username, name, email, role, manager_id, created_at, is_active
            FROM users
            WHERE manager_id = :manager_id AND is_active <> 2
            ORDER BY id DESC
        ');
        $this->db->bind(':manager_id', (int)$manager_id);
        return $this->db->resultSet();
    }

    /** هل لدى الموظف مرؤوسون مباشرون نشطون؟ لعرض لوحة فريقي فقط. */
    public function hasDirectReports($manager_id): bool
    {
        try {
            $this->db->query('SELECT id FROM users
                              WHERE manager_id = :manager_id AND is_active = 1
                              LIMIT 1');
            $this->db->bind(':manager_id', (int)$manager_id);
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    public function emailExistsForOtherUser($email, $excludeId)
    {
        $this->db->query('
            SELECT id FROM users
            WHERE email = :email AND id <> :id
            LIMIT 1
        ');
        $this->db->bind(':email', $email);
        $this->db->bind(':id', (int)$excludeId);
        $this->db->single();
        return $this->db->rowCount() > 0;
    }

    public static function countAll()
    {
        $db = new Database();
        $db->query('SELECT COUNT(*) AS total FROM users WHERE is_active <> 2');
        $result = $db->single();
        return (int)($result->total ?? 0);
    }
}