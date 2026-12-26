<?php

foreach (['Archive', 'OfficialReport', 'Ticket', 'Lab', 'Classroom', 'Asset', 'User', 'ActionLog'] as $archiveClass) {
    if (!class_exists($archiveClass) && defined('APPROOT')
        && is_file(APPROOT . '/models/' . $archiveClass . '.php')) {
        require_once APPROOT . '/models/' . $archiveClass . '.php';
    }
}

/**
 * الأرشيف: كل ملفات النظام بمكان واحد.
 * - يدوي: رفع هنا، خاص بـ storage/archive ويُقدَّم عبر archive/file.
 * - تقارير رسمية وصورها، مرفقات البلاغات، الصور الشخصية والشعار:
 *   تُقرأ من مصادرها بدون نسخ، وروابطها ترجع لسجلها الأصلي.
 * الصلاحيات والعزل حسب القسم مثل صفحات المصدر تماماً.
 */
class ArchiveController extends Controller
{
    private $archiveModel;
    private const MAX_FILE_BYTES = 10485760; // 10MB
    private const MAX_FILES = 20;
    private const ALLOWED = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'webp' => 'image/webp', 'gif' => 'image/gif',
        'pdf' => 'application/pdf', 'txt' => 'text/plain',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv', 'zip' => 'application/zip',
    ];

    public function __construct()
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        if (!$this->canSeeArchive()) {
            flash('access_denied', t('archive_no_permission'), 'alert alert-danger');
            redirect(url('dashboard/index'));
        }
        $this->archiveModel = new Archive();
    }

    // ---------- صلاحيات ----------

    private function can(string $perm): bool
    {
        return function_exists('can') && can($perm);
    }

    private function canSeeArchive(): bool
    {
        // المحاضر/الدكتور: بلاغاته وحجوزاته بس، بدون أرشيف
        if (function_exists('isLecturer') && isLecturer()) {
            return false;
        }
        foreach (['reports.view', 'tickets.view', 'labs.view', 'classrooms.view', 'warehouses_offices.view', 'assets.view', 'users.view'] as $p) {
            if ($this->can($p)) {
                return true;
            }
        }
        return false;
    }

    private function canUpload(): bool
    {
        foreach (['reports.create', 'labs.edit', 'classrooms.edit', 'warehouses_offices.edit', 'assets.edit', 'users.edit'] as $p) {
            if ($this->can($p)) {
                return true;
            }
        }
        return false;
    }

    private function isManagerOrSuper(): bool
    {
        if (function_exists('isSuperAdmin') && isSuperAdmin()) {
            return true;
        }
        $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : (function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? ''));
        return in_array((string)$role, ['manager', 'superadmin'], true);
    }

    private function uid(): int
    {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    private function section(): ?string
    {
        return function_exists('departmentScopeSection') ? departmentScopeSection() : null;
    }

    /** قسم نوع الكيان أو null لغير المرتبط بقسم */
    private function entitySection(string $etype): ?string
    {
        return ['lab' => 'labs', 'classroom' => 'classrooms',
            'warehouse' => 'warehouses_offices', 'office' => 'warehouses_offices'][$etype] ?? null;
    }

    /** رؤية عنصر يدوي: صاحبه/المدير، أو صلاحية عرض قسمه، مع عزل القسم */
    private function canSeeManual($item): bool
    {
        $etype = Archive::normalizeEntityType((string)($item->entity_type ?? 'general'));
        $section = $this->section();
        $entitySection = $this->entitySection($etype);
        if ($section !== null && $entitySection !== null && $section !== $entitySection) {
            return false;
        }
        if ((int)($item->created_by ?? 0) === $this->uid() && $this->uid() > 0) {
            return true;
        }
        if ($this->isManagerOrSuper()) {
            return true;
        }
        $perm = ['lab' => 'labs.view', 'classroom' => 'classrooms.view',
            'warehouse' => 'warehouses_offices.view', 'office' => 'warehouses_offices.view',
            'asset' => 'assets.view', 'user' => 'users.view',
            'general' => 'reports.view'][$etype];
        return $this->can($perm);
    }

    private function canManageManual($item): bool
    {
        return $this->canSeeManual($item)
            && ((int)($item->created_by ?? 0) === $this->uid() || $this->isManagerOrSuper());
    }

    /** صلاحية الربط/الرفع لنوع كيان */
    private function canLinkEntity(string $etype): bool
    {
        $section = $this->section();
        $entitySection = $this->entitySection($etype);
        if ($section !== null && $entitySection !== null && $section !== $entitySection) {
            return false;
        }
        $perm = ['lab' => 'labs.edit', 'classroom' => 'classrooms.edit',
            'warehouse' => 'warehouses_offices.edit', 'office' => 'warehouses_offices.edit',
            'asset' => 'assets.edit', 'user' => 'users.edit',
            'general' => 'reports.create'][$etype] ?? 'reports.create';
        return $this->can($perm) || $this->isManagerOrSuper();
    }

    private function log(string $type, ?int $id, string $name, string $note): void
    {
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module' => 'archive', 'action_type' => $type,
                'item_id' => $id, 'item_name' => $name, 'note' => $note,
            ]);
        }
    }

    // ---------- تجميع العناصر ----------

    private function fileKind(string $name, string $mime = ''): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) || strpos($mime, 'image/') === 0) {
            return 'image';
        }
        if ($ext === 'pdf' || $mime === 'application/pdf') {
            return 'pdf';
        }
        if (in_array($ext, ['xls', 'xlsx', 'csv'], true)) {
            return 'sheet';
        }
        if (in_array($ext, ['doc', 'docx', 'txt'], true)) {
            return 'doc';
        }
        if ($ext === 'zip') {
            return 'zip';
        }
        return 'file';
    }

    private function diskSize(?string $full): int
    {
        return ($full !== null && is_file($full)) ? (int)filesize($full) : 0;
    }

    /** كل العناصر المرئية للمستخدم بصيغة موحدة */
    private function collectItems(): array
    {
        $items = [];

        foreach ($this->archiveModel->listManual() as $row) {
            if (!$this->canSeeManual($row)) {
                continue;
            }
            $items[] = [
                'source' => 'manual', 'id' => (int)$row->id,
                'title' => (string)$row->title,
                'category' => Archive::normalizeCategory((string)$row->category),
                'entity_type' => Archive::normalizeEntityType((string)$row->entity_type),
                'entity_id' => (int)($row->entity_id ?? 0),
                'entity_name' => (string)($row->entity_name ?? ''),
                'file_name' => (string)($row->original_name ?? ''),
                'kind' => $this->fileKind((string)($row->original_name ?? ''), (string)($row->mime ?? '')),
                'size' => (int)($row->size_bytes ?? 0),
                'date' => (string)($row->created_at ?? ''),
                'by' => (string)($row->creator_name ?? ''),
                'notes' => (string)($row->notes ?? ''),
                'file_url' => url('archive/file', ['type' => 'manual', 'id' => (int)$row->id]),
                'download_url' => url('archive/file', ['type' => 'manual', 'id' => (int)$row->id, 'download' => 1]),
                'source_url' => $this->entityUrl((string)$row->entity_type, (int)($row->entity_id ?? 0)),
                'manage' => $this->canManageManual($row),
                'row' => $row,
            ];
        }

        if ($this->can('reports.view') && class_exists('OfficialReport')) {
            try {
                $official = new OfficialReport();
                $reportsById = [];
                foreach ($official->getAll([]) as $report) {
                    $reportsById[(int)$report->id] = $report;
                    $items[] = [
                        'source' => 'official_report', 'id' => (int)$report->id,
                        'title' => renamedTicketSubject((string)($report->subject ?? '')),
                        'category' => 'document', 'entity_type' => 'general', 'entity_id' => 0,
                        'entity_name' => t('archive_source_official'),
                        'file_name' => '', 'kind' => 'doc', 'size' => 0,
                        'date' => (string)($report->created_at ?? ''),
                        'by' => (string)($report->creator_name ?? ''),
                        'notes' => '',
                        'file_url' => url('reports/official_print', ['id' => (int)$report->id]),
                        'download_url' => '',
                        'source_url' => url('reports/official'),
                        'manage' => false, 'row' => null,
                    ];
                }
                foreach ($this->archiveModel->listOfficialPhotos() as $photo) {
                    if (!isset($reportsById[(int)$photo->report_id])) {
                        continue; // تقرير برا عزل القسم
                    }
                    $full = $this->resolveOfficialPhoto((string)$photo->file_path);
                    $items[] = [
                        'source' => 'official_photo', 'id' => (int)$photo->id,
                        'title' => trim((string)($photo->caption ?? '')) !== ''
                            ? (string)$photo->caption : (string)($photo->report_subject ?? ''),
                        'category' => 'photo', 'entity_type' => 'general', 'entity_id' => 0,
                        'entity_name' => (string)($photo->report_subject ?? ''),
                        'file_name' => basename((string)$photo->file_path),
                        'kind' => 'image', 'size' => $this->diskSize($full),
                        'date' => (string)($photo->created_at ?? ''),
                        'by' => '', 'notes' => '',
                        'file_url' => url('archive/file', ['type' => 'official_photo', 'id' => (int)$photo->id]),
                        'download_url' => url('archive/file', ['type' => 'official_photo', 'id' => (int)$photo->id, 'download' => 1]),
                        'source_url' => url('reports/official_print', ['id' => (int)$photo->report_id]),
                        'manage' => false, 'row' => null,
                    ];
                }
            } catch (Throwable $e) {
                error_log('[Archive official] ' . $e->getMessage());
            }
        }

        if ($this->can('tickets.view') && class_exists('Ticket')) {
            try {
                $ticketModel = new Ticket(); // يضمن أعمدة البلاغات الحديثة
                foreach ($this->archiveModel->listTicketAttachments() as $att) {
                    if (!$this->canSeeTicketAttachment($att, $ticketModel)) {
                        continue;
                    }
                    $full = $this->resolveTicketFile((string)$att->file_path, (int)$att->ticket_id);
                    $name = trim((string)($att->original_name ?? '')) !== ''
                        ? (string)$att->original_name : basename((string)$att->file_path);
                    $items[] = [
                        'source' => 'ticket', 'id' => (int)$att->id,
                        'title' => $name,
                        'category' => $this->fileKind($name) === 'image' ? 'photo' : 'document',
                        'entity_type' => 'general', 'entity_id' => 0,
                        'entity_name' => renamedTicketSubject((string)($att->ticket_subject ?? '')),
                        'file_name' => $name, 'kind' => $this->fileKind($name),
                        'size' => $this->diskSize($full),
                        'date' => (string)($att->created_at ?? ''),
                        'by' => (string)($att->uploader_name ?? ''),
                        'notes' => '',
                        'file_url' => url('archive/file', ['type' => 'ticket', 'id' => (int)$att->id]),
                        'download_url' => url('archive/file', ['type' => 'ticket', 'id' => (int)$att->id, 'download' => 1]),
                        'source_url' => url('tickets/show', ['id' => (int)$att->ticket_id]),
                        'manage' => false, 'row' => null,
                    ];
                }
            } catch (Throwable $e) {
                error_log('[Archive tickets] ' . $e->getMessage());
            }
        }

        if ($this->can('users.view')) {
            foreach ($this->archiveModel->listAvatars() as $user) {
                $full = $this->resolveAvatar((string)$user->avatar);
                $items[] = [
                    'source' => 'avatar', 'id' => (int)$user->id,
                    'title' => t('archive_avatar_of', ['name' => (string)$user->name]),
                    'category' => 'photo', 'entity_type' => 'user', 'entity_id' => (int)$user->id,
                    'entity_name' => (string)$user->name,
                    'file_name' => basename((string)$user->avatar), 'kind' => 'image',
                    'size' => $this->diskSize($full),
                    'date' => (string)($user->created_at ?? ''),
                    'by' => (string)$user->name, 'notes' => '',
                    'file_url' => url('archive/file', ['type' => 'avatar', 'id' => (int)$user->id]),
                    'download_url' => url('archive/file', ['type' => 'avatar', 'id' => (int)$user->id, 'download' => 1]),
                    'source_url' => url('users/show', ['id' => (int)$user->id]),
                    'manage' => false, 'row' => null,
                ];
            }
        }

        $logo = $this->siteLogoFile();
        if ($logo !== null) {
            $items[] = [
                'source' => 'logo', 'id' => 0,
                'title' => t('archive_site_logo'),
                'category' => 'photo', 'entity_type' => 'general', 'entity_id' => 0,
                'entity_name' => t('archive_source_system'),
                'file_name' => basename($logo), 'kind' => 'image',
                'size' => $this->diskSize($logo), 'date' => date('Y-m-d H:i:s', (int)filemtime($logo)),
                'by' => '', 'notes' => '',
                'file_url' => url('archive/file', ['type' => 'logo']),
                'download_url' => url('archive/file', ['type' => 'logo', 'download' => 1]),
                'source_url' => $this->can('settings.view') ? url('settings/index') : '',
                'manage' => false, 'row' => null,
            ];
        }

        usort($items, fn($a, $b) => strcmp((string)$b['date'], (string)$a['date']));
        return $items;
    }

    private function canSeeTicketAttachment($att, $ticketModel): bool
    {
        if (function_exists('isSuperAdmin') && isSuperAdmin()) {
            return true;
        }
        $ticket = (object)[
            'id' => (int)$att->ticket_id, 'team' => $att->team ?? '',
            'source' => $att->source ?? '', 'lab_id' => $att->lab_id ?? null,
            'classroom_id' => $att->classroom_id ?? null,
            'created_by' => $att->created_by ?? null,
            'requested_for_user_id' => $att->requested_for_user_id ?? null,
            'assigned_to' => $att->assigned_to ?? null,
            'reporter_email' => $att->reporter_email ?? '',
            'reporter_phone' => $att->reporter_phone ?? '',
            'beneficiary_id' => $att->beneficiary_id ?? null,
            'places' => [],
        ];
        if ($this->section() !== null) {
            try {
                $ticket->places = $ticketModel->getPlacesForTicket((int)$att->ticket_id);
            } catch (Throwable $e) {
                $ticket->places = [];
            }
            if (function_exists('canAccessDepartmentTicket') && !canAccessDepartmentTicket($ticket)) {
                return false;
            }
        }
        if (function_exists('canAccessTicketRow') && canAccessTicketRow($ticket)) {
            return true;
        }
        try {
            return method_exists($ticketModel, 'ticketPlaceInScope')
                && $ticketModel->ticketPlaceInScope((int)$att->ticket_id);
        } catch (Throwable $e) {
            return false;
        }
    }

    private function entityUrl(string $etype, int $eid): string
    {
        if ($eid <= 0) {
            return '';
        }
        switch (Archive::normalizeEntityType($etype)) {
            case 'lab': return url('labs/show', ['id' => $eid]);
            case 'classroom': return url('classrooms/show', ['id' => $eid]);
            case 'warehouse':
            case 'office': return url('places/show', ['id' => $eid]);
            case 'asset': return url('assets/show', ['id' => $eid]);
            case 'user': return url('users/show', ['id' => $eid]);
            default: return '';
        }
    }

    /** خيارات الربط: كيانات يقدر يشوفها ويربط لها */
    private function entityOptions(): array
    {
        $options = ['asset' => [], 'lab' => [], 'classroom' => [], 'warehouse' => [], 'office' => [], 'user' => []];
        try {
            if ($this->canLinkEntity('lab') && class_exists('Lab')) {
                foreach ((new Lab())->getAll('', '', null) as $lab) {
                    $options['lab'][] = ['id' => (int)$lab->id, 'name' => (string)$lab->name];
                    if (count($options['lab']) >= 500) break;
                }
            }
        } catch (Throwable $e) {
        }
        try {
            if ($this->canLinkEntity('classroom') && class_exists('Classroom')) {
                foreach ((new Classroom())->getAll('', '', null) as $room) {
                    $options['classroom'][] = ['id' => (int)$room->id, 'name' => (string)$room->name];
                    if (count($options['classroom']) >= 500) break;
                }
            }
        } catch (Throwable $e) {
        }
        try {
            if (class_exists('Classroom')) {
                foreach (['warehouse', 'office'] as $ptype) {
                    if (!$this->canLinkEntity($ptype)) continue;
                    foreach ((new Classroom())->getAll('', '', null, [$ptype]) as $room) {
                        $options[$ptype][] = ['id' => (int)$room->id, 'name' => (string)$room->name];
                        if (count($options[$ptype]) >= 500) break;
                    }
                }
            }
        } catch (Throwable $e) {
        }
        try {
            if ($this->canLinkEntity('asset') && class_exists('Asset')) {
                foreach ((new Asset())->getAllAssets() as $asset) {
                    $name = trim((string)($asset->name ?? $asset->asset_name ?? ''));
                    if ($name === '') {
                        $name = '#' . (int)$asset->id;
                    }
                    $options['asset'][] = ['id' => (int)$asset->id, 'name' => $name];
                    if (count($options['asset']) >= 500) break;
                }
            }
        } catch (Throwable $e) {
        }
        try {
            if ($this->canLinkEntity('user') && class_exists('User')) {
                foreach ((new User())->getUsers() as $user) {
                    $options['user'][] = ['id' => (int)$user->id, 'name' => (string)($user->name ?? '')];
                    if (count($options['user']) >= 500) break;
                }
            }
        } catch (Throwable $e) {
        }
        return $options;
    }

    /** اسم الكيان من الخيارات المسموحة؛ '' لو غير موجود/غير مسموح */
    private function resolveEntityName(string $etype, int $eid, array $options): string
    {
        if ($etype === 'general' || $eid <= 0) {
            return '';
        }
        foreach (($options[$etype] ?? []) as $opt) {
            if ((int)$opt['id'] === $eid) {
                return (string)$opt['name'];
            }
        }
        return '';
    }

    // ---------- الصفحة ----------

    public function index()
    {
        $q = trim((string)($_GET['q'] ?? ''));
        $source = trim((string)($_GET['source'] ?? ''));
        $category = trim((string)($_GET['category'] ?? ''));
        $etype = trim((string)($_GET['entity_type'] ?? ''));
        $dateFrom = trim((string)($_GET['date_from'] ?? ''));
        $dateTo = trim((string)($_GET['date_to'] ?? ''));

        $all = $this->collectItems();
        $stats = ['total' => count($all), 'files' => 0, 'size' => 0,
            'manual' => 0, 'official' => 0, 'ticket' => 0];
        foreach ($all as $item) {
            if ($item['file_name'] !== '') {
                $stats['files']++;
            }
            $stats['size'] += (int)$item['size'];
            if ($item['source'] === 'manual') $stats['manual']++;
            if (strpos($item['source'], 'official') === 0) $stats['official']++;
            if ($item['source'] === 'ticket') $stats['ticket']++;
        }

        $items = array_values(array_filter($all, function ($item) use ($q, $source, $category, $etype, $dateFrom, $dateTo) {
            if ($source !== '' && $item['source'] !== $source) return false;
            if ($category !== '' && $item['category'] !== $category) return false;
            if ($etype !== '' && $item['entity_type'] !== $etype) return false;
            $day = substr((string)$item['date'], 0, 10);
            if ($dateFrom !== '' && $day !== '' && $day < $dateFrom) return false;
            if ($dateTo !== '' && $day !== '' && $day > $dateTo) return false;
            if ($q !== '') {
                $hay = mb_strtolower($item['title'] . ' ' . $item['file_name'] . ' '
                    . $item['entity_name'] . ' ' . $item['by'] . ' ' . $item['notes']);
                if (mb_strpos($hay, mb_strtolower($q)) === false) return false;
            }
            return true;
        }));

        $editing = null;
        $editId = (int)($_GET['edit'] ?? 0);
        if ($editId > 0) {
            $row = $this->archiveModel->getById($editId);
            if ($row && $this->canManageManual($row)) {
                $editing = $row;
            }
        }

        $this->view('archive/index', [
            'items' => $items, 'stats' => $stats,
            'filters' => ['q' => $q, 'source' => $source, 'category' => $category,
                'entity_type' => $etype, 'date_from' => $dateFrom, 'date_to' => $dateTo],
            'can_upload' => $this->canUpload(),
            'can_link' => [
                'general' => $this->canLinkEntity('general'),
                'asset' => $this->canLinkEntity('asset'),
                'lab' => $this->canLinkEntity('lab'),
                'classroom' => $this->canLinkEntity('classroom'),
                'warehouse' => $this->canLinkEntity('warehouse'),
                'office' => $this->canLinkEntity('office'),
                'user' => $this->canLinkEntity('user'),
            ],
            'entity_options' => $this->entityOptions(),
            'editing' => $editing,
        ]);
    }

    // ---------- رفع يدوي ----------

    private function storageDir(): string
    {
        return dirname(APPROOT) . '/storage/archive/';
    }

    public function upload()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('archive/index'));
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('archive/index'));
        }
        if (!$this->canUpload()) {
            flash('archive_msg', t('archive_no_permission'), 'alert alert-danger');
            redirect(url('archive/index'));
        }
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 190);
        $category = Archive::normalizeCategory((string)($_POST['category'] ?? 'general'));
        $etype = Archive::normalizeEntityType((string)($_POST['entity_type'] ?? 'general'));
        $eid = (int)($_POST['entity_id'] ?? 0);
        $notes = trim((string)($_POST['notes'] ?? ''));

        if (!$this->canLinkEntity($etype)) {
            flash('archive_msg', t('archive_err_entity_perm'), 'alert alert-danger');
            redirect(url('archive/index'));
        }
        $entityName = '';
        if ($etype !== 'general') {
            $entityName = $this->resolveEntityName($etype, $eid, $this->entityOptions());
            if ($entityName === '') {
                flash('archive_msg', t('archive_err_entity'), 'alert alert-danger');
                redirect(url('archive/index'));
            }
        } else {
            $eid = 0;
        }

        $files = $this->normalizeFiles($_FILES['files'] ?? null);
        if ($files === []) {
            flash('archive_msg', t('archive_err_no_files'), 'alert alert-danger');
            redirect(url('archive/index'));
        }
        if (count($files) > self::MAX_FILES) {
            flash('archive_msg', t('archive_err_too_many', ['max' => self::MAX_FILES]), 'alert alert-danger');
            redirect(url('archive/index'));
        }

        $dir = $this->storageDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $saved = 0;
        $failed = [];
        foreach ($files as $file) {
            $orig = (string)($file['name'] ?? '');
            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                || !isset(self::ALLOWED[$ext])
                || (int)($file['size'] ?? 0) <= 0
                || (int)($file['size'] ?? 0) > self::MAX_FILE_BYTES
                || !$this->mimeOk((string)($file['tmp_name'] ?? ''), $ext)) {
                $failed[] = $orig;
                continue;
            }
            $newName = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (!move_uploaded_file((string)$file['tmp_name'], $dir . $newName)) {
                $failed[] = $orig;
                continue;
            }
            $itemTitle = $title !== '' ? $title : pathinfo($orig, PATHINFO_FILENAME);
            if (count($files) > 1 && $title !== '') {
                $itemTitle = $title . ' — ' . pathinfo($orig, PATHINFO_FILENAME);
            }
            $id = $this->archiveModel->create([
                'title' => mb_substr($itemTitle, 0, 190), 'category' => $category,
                'entity_type' => $etype, 'entity_id' => $eid, 'entity_name' => $entityName,
                'file_path' => 'storage/archive/' . $newName, 'original_name' => $orig,
                'mime' => self::ALLOWED[$ext], 'size_bytes' => (int)$file['size'],
                'notes' => $notes, 'created_by' => $this->uid(),
            ]);
            if ($id > 0) {
                $saved++;
                $this->log('create', $id, $itemTitle, $orig);
            } else {
                @unlink($dir . $newName);
                $failed[] = $orig;
            }
        }

        if ($saved > 0 && $failed === []) {
            flash('archive_msg', t('archive_uploaded', ['count' => $saved]));
        } elseif ($saved > 0) {
            flash('archive_msg', t('archive_uploaded_partial', [
                'count' => $saved, 'files' => implode('، ', $failed)]), 'alert alert-warning');
        } else {
            flash('archive_msg', t('archive_err_upload_failed', [
                'files' => implode('، ', $failed)]), 'alert alert-danger');
        }
        redirect(url('archive/index'));
    }

    private function normalizeFiles($files): array
    {
        if (!is_array($files) || !isset($files['name'])) {
            return [];
        }
        if (!is_array($files['name'])) {
            return ((int)($files['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) ? [] : [$files];
        }
        $out = [];
        foreach ($files['name'] as $i => $name) {
            if ((int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = [
                'name' => (string)$name,
                'tmp_name' => (string)($files['tmp_name'][$i] ?? ''),
                'size' => (int)($files['size'][$i] ?? 0),
                'error' => (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            ];
        }
        return $out;
    }

    private function mimeOk(string $tmp, string $ext): bool
    {
        if ($tmp === '' || !is_file($tmp)) {
            return false;
        }
        $mime = '';
        if (function_exists('mime_content_type')) {
            $mime = (string)@mime_content_type($tmp);
        } elseif (class_exists('finfo')) {
            $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        }
        if ($mime === '') {
            return true; // الامتداد والحجم انفحصا، والمحتوى ما يُنفَّذ أبداً
        }
        $ok = [
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
            'webp' => ['image/webp'], 'gif' => ['image/gif'],
            'pdf' => ['application/pdf'], 'txt' => ['text/plain'],
            'csv' => ['text/plain', 'text/csv', 'application/csv'],
            'zip' => ['application/zip', 'application/x-zip-compressed'],
            'doc' => ['application/msword', 'application/octet-stream'],
            'xls' => ['application/vnd.ms-excel', 'application/octet-stream'],
            'docx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'xlsx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        ];
        return in_array($mime, $ok[$ext] ?? [], true);
    }

    public function update()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('archive/index'));
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('archive/index'));
        }
        $id = (int)($_POST['id'] ?? 0);
        $row = $id > 0 ? $this->archiveModel->getById($id) : null;
        if (!$row || !$this->canManageManual($row)) {
            flash('archive_msg', t('archive_not_found'), 'alert alert-danger');
            redirect(url('archive/index'));
        }
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 190);
        if ($title === '') {
            flash('archive_msg', t('archive_err_title'), 'alert alert-danger');
            redirect(url('archive/index', ['edit' => $id]));
        }
        $etype = Archive::normalizeEntityType((string)($_POST['entity_type'] ?? 'general'));
        $eid = (int)($_POST['entity_id'] ?? 0);
        if (!$this->canLinkEntity($etype)) {
            flash('archive_msg', t('archive_err_entity_perm'), 'alert alert-danger');
            redirect(url('archive/index', ['edit' => $id]));
        }
        $entityName = '';
        if ($etype !== 'general') {
            $entityName = $this->resolveEntityName($etype, $eid, $this->entityOptions());
            if ($entityName === '') {
                flash('archive_msg', t('archive_err_entity'), 'alert alert-danger');
                redirect(url('archive/index', ['edit' => $id]));
            }
        } else {
            $eid = 0;
        }
        $ok = $this->archiveModel->updateMeta($id, [
            'title' => $title, 'category' => (string)($_POST['category'] ?? 'general'),
            'entity_type' => $etype, 'entity_id' => $eid, 'entity_name' => $entityName,
            'notes' => trim((string)($_POST['notes'] ?? '')),
        ]);
        if ($ok) {
            $this->log('update', $id, $title, '');
            flash('archive_msg', t('archive_updated'));
        } else {
            flash('archive_msg', t('archive_err_save'), 'alert alert-danger');
        }
        redirect(url('archive/index'));
    }

    public function delete()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('archive/index'));
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('archive/index'));
        }
        $id = (int)($_POST['id'] ?? 0);
        $row = $id > 0 ? $this->archiveModel->getById($id) : null;
        if (!$row || !$this->canManageManual($row)) {
            flash('archive_msg', t('archive_not_found'), 'alert alert-danger');
            redirect(url('archive/index'));
        }
        if ($this->archiveModel->delete($id)) {
            $full = $this->resolveManualFile((string)$row->file_path);
            if ($full !== null && is_file($full)) {
                @unlink($full);
            }
            $this->log('delete', $id, (string)$row->title, (string)($row->original_name ?? ''));
            flash('archive_msg', t('archive_deleted'));
        } else {
            flash('archive_msg', t('archive_err_save'), 'alert alert-danger');
        }
        redirect(url('archive/index'));
    }

    // ---------- تقديم الملفات ----------

    public function file()
    {
        $type = trim((string)($_GET['type'] ?? ''));
        $id = (int)($_GET['id'] ?? 0);
        $download = !empty($_GET['download']);
        $full = null;
        $name = '';

        if ($type === 'manual') {
            $row = $id > 0 ? $this->archiveModel->getById($id) : null;
            if (!$row || !$this->canSeeManual($row)) {
                $this->deny(404);
            }
            $full = $this->resolveManualFile((string)$row->file_path);
            $name = (string)($row->original_name ?? '');
        } elseif ($type === 'official_photo') {
            if (!$this->can('reports.view') || !class_exists('OfficialReport')) {
                $this->deny(403);
            }
            $official = new OfficialReport();
            $photo = $id > 0 ? $official->getPhoto($id) : null;
            if (!$photo || !$official->getById((int)$photo->report_id)) {
                $this->deny(404); // getById يطبق عزل القسم
            }
            $full = $this->resolveOfficialPhoto((string)$photo->file_path);
            $name = basename((string)$photo->file_path);
        } elseif ($type === 'ticket') {
            if (!$this->can('tickets.view') || !class_exists('Ticket')) {
                $this->deny(403);
            }
            $ticketModel = new Ticket();
            $att = $id > 0 ? $ticketModel->getAttachmentById($id) : null;
            if (!$att) {
                $this->deny(404);
            }
            $ticket = $ticketModel->getTicketById((int)$att->ticket_id);
            if (!$ticket) {
                $this->deny(404);
            }
            $probe = (object)[
                'ticket_id' => (int)$att->ticket_id, 'team' => $ticket->team ?? '',
                'source' => $ticket->source ?? '', 'lab_id' => $ticket->lab_id ?? null,
                'classroom_id' => $ticket->classroom_id ?? null,
                'created_by' => $ticket->created_by ?? null,
                'requested_for_user_id' => $ticket->requested_for_user_id ?? null,
                'assigned_to' => $ticket->assigned_to ?? null,
                'reporter_email' => $ticket->reporter_email ?? '',
                'reporter_phone' => $ticket->reporter_phone ?? '',
                'beneficiary_id' => $ticket->beneficiary_id ?? null,
            ];
            if (!$this->canSeeTicketAttachment($probe, $ticketModel)) {
                $this->deny(403);
            }
            $full = $this->resolveTicketFile((string)$att->file_path, (int)$att->ticket_id);
            $name = trim((string)($att->original_name ?? '')) !== ''
                ? (string)$att->original_name : basename((string)$att->file_path);
        } elseif ($type === 'avatar') {
            if (!$this->can('users.view') && $id !== $this->uid()) {
                $this->deny(403);
            }
            $user = ($id > 0 && class_exists('User')) ? (new User())->getUserById($id) : null;
            if (!$user || trim((string)($user->avatar ?? '')) === '') {
                $this->deny(404);
            }
            $full = $this->resolveAvatar((string)$user->avatar);
            $name = basename((string)$user->avatar);
        } elseif ($type === 'logo') {
            $full = $this->siteLogoFile();
            $name = $full !== null ? basename($full) : '';
        } else {
            $this->deny(404);
        }

        if ($full === null || !is_file($full)) {
            $this->deny(404);
        }
        $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
        $inline = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'txt'];
        $mime = self::ALLOWED[$ext] ?? 'application/octet-stream';
        if ($ext === 'txt') {
            $mime = 'text/plain; charset=UTF-8';
        }
        $disposition = (!$download && in_array($ext, $inline, true)) ? 'inline' : 'attachment';
        if ($name === '') {
            $name = basename($full);
        }
        $name = (string)preg_replace('/["\r\n\\\\]/', '_', $name);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($full));
        header('Content-Disposition: ' . $disposition . '; filename="' . $name
            . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        readfile($full);
        exit;
    }

    private function deny(int $code): void
    {
        http_response_code($code);
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        echo $code === 403 ? 'Forbidden' : 'Not found';
        exit;
    }

    private function containedFile(string $dir, string $base): ?string
    {
        if ($base === '' || $base === '.' || $base === '..' || basename($base) !== $base) {
            return null;
        }
        $realDir = realpath($dir);
        $realFile = realpath($dir . $base);
        if ($realDir === false || $realFile === false) {
            return null;
        }
        if (strpos($realFile, rtrim($realDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) !== 0) {
            return null;
        }
        return $realFile;
    }

    private function resolveManualFile(string $path): ?string
    {
        $path = str_replace('\\', '/', trim($path));
        if (!preg_match('#(^|/)storage/archive/([A-Za-z0-9._-]+)$#', $path, $m)) {
            return null;
        }
        return $this->containedFile($this->storageDir(), $m[2]);
    }

    private function resolveOfficialPhoto(string $path): ?string
    {
        $path = str_replace('\\', '/', trim($path));
        $root = dirname(APPROOT);
        if (preg_match('#(^|/)storage/official-reports/([A-Za-z0-9._-]+)$#', $path, $m)) {
            return $this->containedFile($root . '/storage/official-reports/', $m[2]);
        }
        if (preg_match('#(^|/)uploads/reports/([A-Za-z0-9._-]+)$#', $path, $m)) {
            return $this->containedFile($root . '/public/uploads/reports/', $m[2]);
        }
        return null;
    }

    private function resolveTicketFile(string $path, int $ticketId): ?string
    {
        $path = str_replace('\\', '/', trim($path));
        $root = dirname(APPROOT);
        if (preg_match('#(^|/)storage/tickets/ticket_(\d+)/([A-Za-z0-9._-]+)$#', $path, $m)) {
            $dir = $root . '/storage/tickets/ticket_' . $ticketId . '/';
        } elseif (preg_match('#(^|/)(?:public/)?uploads/tickets/ticket_(\d+)/([A-Za-z0-9._-]+)$#', $path, $m)) {
            $dir = $root . '/public/uploads/tickets/ticket_' . $ticketId . '/';
        } else {
            return null;
        }
        if ((int)$m[2] !== $ticketId) {
            return null;
        }
        return $this->containedFile($dir, $m[3]);
    }

    private function resolveAvatar(string $avatar): ?string
    {
        $base = basename(str_replace('\\', '/', trim($avatar)));
        return $this->containedFile(dirname(APPROOT) . '/public/uploads/avatars/', $base);
    }

    private function siteLogoFile(): ?string
    {
        try {
            if (function_exists('siteLogoFile') && function_exists('siteLogoDir')) {
                $logo = siteLogoFile();
                if ($logo !== '') {
                    $full = $this->containedFile(siteLogoDir(), $logo);
                    if ($full !== null) {
                        return $full;
                    }
                }
            }
        } catch (Throwable $e) {
        }
        $default = dirname(APPROOT) . '/public/img/rafd-logo.png';
        return is_file($default) ? $default : null;
    }
}
