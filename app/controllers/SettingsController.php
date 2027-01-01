<?php

if (!class_exists('Setting') && defined('APPROOT') && is_file(APPROOT . '/models/Setting.php')) {
    require_once APPROOT . '/models/Setting.php';
}
if (!class_exists('NotificationCenter') && defined('APPROOT') && is_file(APPROOT . '/models/NotificationCenter.php')) {
    require_once APPROOT . '/models/NotificationCenter.php';
}
if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}
if (!class_exists('TicketTemplate') && defined('APPROOT') && is_file(APPROOT . '/models/TicketTemplate.php')) {
    require_once APPROOT . '/models/TicketTemplate.php';
}
if (!class_exists('SolutionTemplate') && defined('APPROOT') && is_file(APPROOT . '/models/SolutionTemplate.php')) {
    require_once APPROOT . '/models/SolutionTemplate.php';
}

class SettingsController extends Controller
{
    private $settingModel;

    public function __construct()
    {
        // إدارة قوالب البلاغات صلاحية مستقلة: صاحبها يدخل الصفحة
        // ويرى بطاقة القوالب فقط دون بقية الإعدادات
        $canSettings = function_exists('can') && can('settings.view');
        $canTemplates = function_exists('can') && can('tickets.templates');
        if (!$canSettings && !$canTemplates) {
            if (function_exists('requireCan')) {
                requireCan('settings.view', 'dashboard/index');
            } elseif (function_exists('requireLogin')) {
                requireLogin();
                redirect(url('dashboard/index'));
                exit;
            }
        }

        $this->settingModel = new Setting();
    }

    private function canViewSettings(): bool
    {
        return function_exists('can') && can('settings.view');
    }

    private function requireTicketTemplates(): void
    {
        if (function_exists('requireCan')) {
            requireCan('tickets.templates', 'dashboard/index');
        }
    }

    public function index()
    {
        $canViewSettings = $this->canViewSettings();
        $settings = $canViewSettings ? $this->settingModel->all() : [];
        $alerts   = $canViewSettings && class_exists('NotificationCenter')
            ? (new NotificationCenter())->getActiveAlerts()
            : [];

        $backups = [];
        try {
            if ($canViewSettings && class_exists('Backup') && (!function_exists('can') || can('settings.backup'))) {
                $backups = Backup::listBackups();
            }
        } catch (Throwable $e) {
            $backups = [];
        }

        // رابط لوحة الإدارة يظهر مرة واحدة بعد إنشائه، ثم يختفي:
        // المخزّن بالإعدادات هو بصمته بس، فما نقدر نعرضه من جديد
        // الرابط بالجلسة له عمر قصير (10 دقائق) ويُمسح بعد أول
        // عرض، فما يجلس بالجلسة لين تنفتح الإعدادات بعد أيام
        $mgmtLinkOnce = '';
        $mgmtOnce = $_SESSION['mgmt_link_once'] ?? null;
        if (is_array($mgmtOnce) && $this->canManageMgmtLink()
            && (int)($mgmtOnce['expires'] ?? 0) >= time()) {
            $mgmtLinkOnce = (string)($mgmtOnce['url'] ?? '');
        }
        unset($_SESSION['mgmt_link_once']);

        $this->view('settings/index', [
            'settings'     => $settings,
            'alerts_count' => count($alerts),
            'backups'      => $backups,
            'can_view_settings' => $canViewSettings,
            'can_mgmt_link' => $canViewSettings && $this->canManageMgmtLink(),
            'can_booking_approval_settings' => $canViewSettings && $this->canManageMgmtLink(),
            'mgmt_link_once' => $mgmtLinkOnce,
            'ticket_templates' => class_exists('TicketTemplate') ? (new TicketTemplate())->all() : [],
            'ticket_template_edit' => class_exists('TicketTemplate')
                ? (new TicketTemplate())->find((int)($_GET['template_edit'] ?? 0)) : null,
            'solution_templates' => class_exists('SolutionTemplate') ? (new SolutionTemplate())->all() : [],
            'solution_template_edit' => class_exists('SolutionTemplate')
                ? (new SolutionTemplate())->find((int)($_GET['solution_template_edit'] ?? 0)) : null,
        ]);
    }

    public function save()
    {
        if (function_exists('requireCan')) {
            requireCan('settings.edit', 'settings/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('settings.edit', 'settings/index');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }

        // 1) حفظ نسخة من الإعدادات القديمة قبل التحديث
        $oldSettings = $this->settingModel->all();

        $payload = [
            'notifications_enabled' => isset($_POST['notifications_enabled']) ? '1' : '0',
            'notify_warranty'       => isset($_POST['notify_warranty']) ? '1' : '0',
            'warranty_days'         => (string)max(1, min(365, (int)($_POST['warranty_days'] ?? 30))),
            'notify_low_stock'      => isset($_POST['notify_low_stock']) ? '1' : '0',
            'notify_sla'            => isset($_POST['notify_sla']) ? '1' : '0',
            'sla_hours_critical'    => (string)max(1, min(2160, (int)($_POST['sla_hours_critical'] ?? 4))),
            'sla_hours_high'        => (string)max(1, min(2160, (int)($_POST['sla_hours_high'] ?? ($_POST['sla_hours'] ?? 24)))),
            'sla_hours_medium'      => (string)max(1, min(2160, (int)($_POST['sla_hours_medium'] ?? 72))),
            'sla_hours_low'         => (string)max(1, min(2160, (int)($_POST['sla_hours_low'] ?? 168))),
            // توافق خلفي: الإعداد العام يتبع أولوية «عالية»
            'sla_hours'             => (string)max(1, min(2160, (int)($_POST['sla_hours_high'] ?? ($_POST['sla_hours'] ?? 24)))),
            'notify_followup'       => isset($_POST['notify_followup']) ? '1' : '0',
            'followup_days'         => (string)max(1, min(90, (int)($_POST['followup_days'] ?? 3))),
            'notify_repeat_fault'   => isset($_POST['notify_repeat_fault']) ? '1' : '0',
            'repeat_fault_threshold'=> (string)max(2, min(20, (int)($_POST['repeat_fault_threshold'] ?? 3))),
            'repeat_fault_window_days'=> (string)max(7, min(365, (int)($_POST['repeat_fault_window_days'] ?? 90))),
            'notify_email_enabled'  => isset($_POST['notify_email_enabled']) ? '1' : '0',
            'notify_email_to'       => trim((string)($_POST['notify_email_to'] ?? '')),
        ];

        // SLA اختياري لكل قسم×أولوية: فارغ = قيمة الأولوية العامة،
        // والمضبوط مقيد 1..2160 ساعة. غياب الحقل (نموذج قديم)
        // يبقي القيمة المحفوظة كما هي.
        $slaDeptLabels = [];
        $slaDepartments = function_exists('defaultTicketDepartments')
            ? defaultTicketDepartments()
            : [['code' => 'classrooms', 'ar' => 'الفصول الدراسية'],
               ['code' => 'computer_labs', 'ar' => 'معامل الحاسب الآلي'],
               ['code' => 'copiers', 'ar' => 'آلات التصوير'],
               ['code' => 'science_labs', 'ar' => 'المعامل والمختبرات'],
               ['code' => 'maintenance', 'ar' => 'الصيانة']];
        $slaPrioLabels = ['critical' => 'عالية جداً', 'high' => 'عالية',
                          'medium' => 'متوسطة', 'low' => 'منخفضة'];
        foreach ($slaDepartments as $dept) {
            foreach ($slaPrioLabels as $prioKey => $prioLabel) {
                $key = 'sla_hours_' . $dept['code'] . '_' . $prioKey;
                $slaDeptLabels[$key] = 'SLA ' . $dept['ar'] . ' — ' . $prioLabel . ' (ساعات)';
                if (!array_key_exists($key, $_POST)) {
                    continue;
                }
                $raw = trim((string)$_POST[$key]);
                $payload[$key] = ($raw === '' || !is_numeric($raw) || (int)$raw <= 0)
                    ? '' : (string)max(1, min(2160, (int)$raw));
            }
        }

        if ($this->settingModel->setMany($payload)) {
            // 2) تسجيل الفروقات بنظام (قبل / بعد) في سجل التدقيق
            if (class_exists('ActionLog')) {
                $boolMap = ['1' => 'مفعّل', '0' => 'معطّل'];
                ActionLog::recordDiff(
                    [
                        'module'      => 'settings',
                        'action_type' => 'update',
                        'item_id'     => 1,
                        'item_name'   => 'إعدادات التنبيهات',
                    ],
                    $oldSettings,
                    $payload,
                    [
                        'notifications_enabled' => 'تشغيل التنبيهات',
                        'notify_warranty'       => 'تنبيه ضمان الأجهزة',
                        'warranty_days'         => 'أيام تنبيه الضمان',
                        'notify_low_stock'      => 'تنبيه نقص قطع الغيار',
                        'notify_sla'            => 'تنبيه SLA للبلاغات',
                        'sla_hours_critical'    => 'SLA عالية جداً (ساعات)',
                        'sla_hours_high'        => 'SLA عالية (ساعات)',
                        'sla_hours_medium'      => 'SLA متوسطة (ساعات)',
                        'sla_hours_low'         => 'SLA منخفضة (ساعات)',
                        'notify_followup'       => 'تنبيه متابعة البلاغات',
                        'followup_days'         => 'أيام تنبيه المتابعة',
                        'notify_repeat_fault'   => 'تنبيه العطل المتكرر',
                        'repeat_fault_threshold'=> 'حد العطل المتكرر',
                        'repeat_fault_window_days'=> 'فترة العطل المتكرر (أيام)',
                        'notify_email_enabled'  => 'إرسال ملخص البريد',
                        'notify_email_to'       => 'البريد المستلم',
                    ] + $slaDeptLabels,
                    [
                        'notifications_enabled' => $boolMap,
                        'notify_warranty'       => $boolMap,
                        'notify_low_stock'      => $boolMap,
                        'notify_sla'            => $boolMap,
                        'notify_followup'       => $boolMap,
                        'notify_repeat_fault'   => $boolMap,
                        'notify_email_enabled'  => $boolMap,
                    ]
                );
            }

            flash('settings_msg', t('msg_settings_saved'));
        } else {
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
        }

        redirect(url('settings/index'));
    }

    public function testEmail()
    {
        if (function_exists('requireCan')) {
            requireCan('settings.edit', 'settings/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('settings.edit', 'settings/index');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }

        if (!class_exists('NotificationCenter')) {
            flash('settings_msg', t('msg_settings_center_missing'), 'alert alert-danger');
            redirect(url('settings/index'));
            return;
        }

        $res = (new NotificationCenter())->sendEmailDigest(true);
        flash('settings_msg', $res['message'], $res['ok'] ? 'alert alert-success' : 'alert alert-warning');
        redirect(url('settings/index'));
    }

    public function test_email()
    {
        $this->testEmail();
    }

    /** التحقق من صلاحية تعديل الإعدادات العامة */
    private function requireSettingsEdit(): void
    {
        if (function_exists('requireCan')) {
            requireCan('settings.edit', 'settings/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('settings.edit', 'settings/index');
        }
    }

    /** النسخ الاحتياطي صلاحية مستقلة: إنشاء وتنزيل وحذف نسخ قاعدة البيانات */
    private function requireBackupEdit(): void
    {
        if (function_exists('requireCan')) {
            requireCan('settings.backup', 'settings/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('settings.backup', 'settings/index');
        }
    }

    /** إنشاء نسخة احتياطية الآن (POST + CSRF) */
    public function backupCreate()
    {
        $this->requireBackupEdit();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }

        try {
            $settings = $this->settingModel->all();
            $keep = max(1, min(30, (int)($settings['backup_keep'] ?? 7)));
            $info = Backup::create($keep);
            $this->settingModel->setMany(['backup_last_date' => date('Y-m-d')]);

            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'settings',
                    'action_type' => 'create',
                    'item_id'     => 0,
                    'item_name'   => 'نسخة احتياطية يدوية',
                    'note'        => 'تم إنشاء نسخة احتياطية: ' . $info['name'],
                ]);
            }
            flash('settings_msg', t('msg_backup_created', ['name' => $info['name']]));
        } catch (Throwable $e) {
            error_log('[SettingsController::backupCreate] ' . $e->getMessage());
            flash('settings_msg', t('msg_backup_create_error'), 'alert alert-danger');
        }

        redirect(url('settings/index'));
    }

    /** تنزيل نسخة احتياطية (GET + صلاحية، اسم ملف مُتحقق منه) */
    public function backupDownload()
    {
        $this->requireBackupEdit();

        $name = basename((string)($_GET['file'] ?? ''));
        $path = class_exists('Backup') ? Backup::pathFor($name) : null;
        if ($path === null) {
            flash('settings_msg', t('msg_backup_not_found'), 'alert alert-danger');
            redirect(url('settings/index'));
            return;
        }

        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'settings',
                'action_type' => 'update',
                'item_id'     => 0,
                'item_name'   => 'تنزيل نسخة احتياطية',
                'note'        => 'تم تنزيل النسخة الاحتياطية: ' . $name,
            ]);
        }

        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/sql; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($path));
        header('Pragma: no-cache');
        header('Expires: 0');
        readfile($path);
        exit;
    }

    /** حذف نسخة احتياطية (POST + CSRF) */
    public function backupDelete()
    {
        $this->requireBackupEdit();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }

        $name = basename((string)($_POST['file'] ?? ''));
        if (class_exists('Backup') && Backup::delete($name)) {
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'settings',
                    'action_type' => 'delete',
                    'item_id'     => 0,
                    'item_name'   => 'حذف نسخة احتياطية',
                    'note'        => 'تم حذف النسخة الاحتياطية: ' . $name,
                ]);
            }
            flash('settings_msg', t('msg_backup_deleted', ['name' => $name]));
        } else {
            flash('settings_msg', t('msg_backup_not_found'), 'alert alert-danger');
        }

        redirect(url('settings/index'));
    }

    /** حفظ إعدادات النسخ الاحتياطي: التلقائي وعدد النسخ المحفوظة (POST + CSRF) */
    public function backupSaveSettings()
    {
        $this->requireBackupEdit();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }

        $payload = [
            'backup_auto' => isset($_POST['backup_auto']) ? '1' : '0',
            'backup_keep' => (string)max(1, min(30, (int)($_POST['backup_keep'] ?? 7))),
        ];

        if ($this->settingModel->setMany($payload)) {
            // إعادة الفحص اليومي في هذه الجلسة بعد تغيير الإعداد
            unset($_SESSION['backup_checked_date']);
            try {
                if (class_exists('Backup')) {
                    Backup::prune((int)$payload['backup_keep']);
                }
            } catch (Throwable $e) {
                error_log('[SettingsController::backupSaveSettings] ' . $e->getMessage());
            }
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'settings',
                    'action_type' => 'update',
                    'item_id'     => 0,
                    'item_name'   => 'إعدادات النسخ الاحتياطي',
                    'note'        => 'التلقائي: ' . ($payload['backup_auto'] === '1' ? 'مفعّل' : 'معطّل')
                        . '، عدد النسخ المحفوظة: ' . $payload['backup_keep'],
                ]);
            }
            flash('settings_msg', t('msg_backup_settings_saved'));
        } else {
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
        }

        redirect(url('settings/index'));
    }
    /** حفظ هوية الموقع: الاسم والجهة والشعار (POST + CSRF) */
    public function identitySave()
    {
        $this->requireSettingsEdit();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }

        $oldSettings = $this->settingModel->all();
        $payload = [
            'site_name_ar' => mb_substr(trim((string)($_POST['site_name_ar'] ?? '')), 0, 120),
            'site_name_en' => mb_substr(trim((string)($_POST['site_name_en'] ?? '')), 0, 120),
            'org_name_ar'  => mb_substr(trim((string)($_POST['org_name_ar'] ?? '')), 0, 190),
            'org_name_en'  => mb_substr(trim((string)($_POST['org_name_en'] ?? '')), 0, 190),
        ];

        $newLogoFile = '';
        if (isset($_FILES['site_logo']) && (int)($_FILES['site_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upErr   = (int)$_FILES['site_logo']['error'];
            $tmpPath = (string)($_FILES['site_logo']['tmp_name'] ?? '');
            $size    = (int)($_FILES['site_logo']['size'] ?? 0);

            if ($upErr === UPLOAD_ERR_INI_SIZE || $upErr === UPLOAD_ERR_FORM_SIZE || $size > 2 * 1024 * 1024) {
                flash('settings_msg', t('msg_identity_logo_too_large'), 'alert alert-danger');
                redirect(url('settings/index'));
                return;
            }
            if ($upErr !== UPLOAD_ERR_OK || $tmpPath === '' || !is_uploaded_file($tmpPath)) {
                flash('settings_msg', t('msg_identity_logo_upload_error'), 'alert alert-danger');
                redirect(url('settings/index'));
                return;
            }

            $info = @getimagesize($tmpPath);
            $mimeMap = [
                'image/png'  => 'png',
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
            ];
            $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
            if (!isset($mimeMap[$mime])) {
                flash('settings_msg', t('msg_identity_logo_invalid'), 'alert alert-danger');
                redirect(url('settings/index'));
                return;
            }

            $dir = function_exists('siteLogoDir')
                ? siteLogoDir()
                : dirname(APPROOT) . '/public/uploads/logo/';
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
                flash('settings_msg', t('msg_identity_logo_upload_error'), 'alert alert-danger');
                redirect(url('settings/index'));
                return;
            }
            if (!is_file($dir . 'index.html')) {
                @file_put_contents($dir . 'index.html', '');
            }
            if (!is_file($dir . '.htaccess')) {
                @file_put_contents($dir . '.htaccess', "<FilesMatch \"\\.(php|phtml|phar)$\">\n    Require all denied\n</FilesMatch>\n");
            }

            $newLogoFile = 'logo_' . bin2hex(random_bytes(8)) . '.' . $mimeMap[$mime];
            if (!move_uploaded_file($tmpPath, $dir . $newLogoFile)) {
                flash('settings_msg', t('msg_identity_logo_upload_error'), 'alert alert-danger');
                redirect(url('settings/index'));
                return;
            }
            $payload['site_logo'] = $newLogoFile;
        }

        if (!$this->settingModel->setMany($payload)) {
            if ($newLogoFile !== '') {
                $dir = function_exists('siteLogoDir') ? siteLogoDir() : dirname(APPROOT) . '/public/uploads/logo/';
                @unlink($dir . $newLogoFile);
            }
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
            redirect(url('settings/index'));
            return;
        }

        // حذف ملف الشعار القديم بعد نجاح الحفظ
        if ($newLogoFile !== '') {
            $oldLogo = basename((string)($oldSettings['site_logo'] ?? ''));
            if ($oldLogo !== '' && $oldLogo !== $newLogoFile
                && preg_match('/^logo_[a-f0-9]+\.(png|jpg|webp)$/', $oldLogo)) {
                $dir = function_exists('siteLogoDir') ? siteLogoDir() : dirname(APPROOT) . '/public/uploads/logo/';
                @unlink($dir . $oldLogo);
            }
        }

        if (class_exists('ActionLog')) {
            ActionLog::recordDiff(
                [
                    'module'      => 'settings',
                    'action_type' => 'update',
                    'item_id'     => 1,
                    'item_name'   => 'هوية الموقع',
                ],
                $oldSettings,
                $payload,
                [
                    'site_name_ar' => 'اسم الموقع (عربي)',
                    'site_name_en' => 'اسم الموقع (إنجليزي)',
                    'org_name_ar'  => 'اسم الجهة (عربي)',
                    'org_name_en'  => 'اسم الجهة (إنجليزي)',
                    'site_logo'    => 'الشعار',
                ]
            );
        }

        flash('settings_msg', t('msg_identity_saved'));
        redirect(url('settings/index'));
    }

    /** حذف الشعار والرجوع للنص الافتراضي (POST + CSRF) */
    public function identityDeleteLogo()
    {
        $this->requireSettingsEdit();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }

        $settings = $this->settingModel->all();
        $oldLogo  = basename((string)($settings['site_logo'] ?? ''));
        if ($this->settingModel->setMany(['site_logo' => ''])) {
            if ($oldLogo !== '' && preg_match('/^logo_[a-f0-9]+\.(png|jpg|webp)$/', $oldLogo)) {
                $dir = function_exists('siteLogoDir') ? siteLogoDir() : dirname(APPROOT) . '/public/uploads/logo/';
                @unlink($dir . $oldLogo);
            }
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'settings',
                    'action_type' => 'delete',
                    'item_id'     => 1,
                    'item_name'   => 'هوية الموقع',
                    'note'        => 'تم حذف شعار الموقع والعودة إلى الشعار النصي الأساسي',
                ]);
            }
            flash('settings_msg', t('msg_identity_logo_deleted'));
        } else {
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
        }

        redirect(url('settings/index'));
    }


    /** رابط لوحة الإدارة للمدير والمشرف العام بس، وبصلاحية تعديل الإعدادات */
    private function canManageMgmtLink(): bool
    {
        $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : mb_strtolower(trim((string)($_SESSION['user_role'] ?? '')));
        if (!in_array($role, ['manager', 'superadmin'], true)) {
            return false;
        }
        return !function_exists('can') || can('settings.edit');
    }

    /**
     * لوحة إدارة برابط سري (POST + CSRF):
     * generate = إنشاء/تجديد الرابط وتفعيله ويظهر مرة واحدة،
     * enable/disable = تشغيل/إيقاف بنفس الرابط، revoke = إلغاء نهائي.
     * المخزّن SHA-256 للرمز بس، والرمز نفسه ما يدخل سجل الحركات.
     */
    public function mgmtLink()
    {
        if (!$this->canManageMgmtLink()) {
            flash('access_denied', t('msg_mgmt_link_no_permission'), 'alert alert-danger');
            redirect(url('settings/index'));
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }

        $action = (string)($_POST['mgmt_action'] ?? '');
        $settings = $this->settingModel->all();
        $hasToken = trim((string)($settings['mgmt_link_token_hash'] ?? '')) !== '';
        $payload = null;
        $note = '';
        $messageKey = 'msg_mgmt_link_saved';

        if ($action === 'generate') {
            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $payload = [
                'mgmt_link_enabled' => '1',
                'mgmt_link_token_hash' => hash('sha256', $token),
            ];
            $note = $hasToken ? 'تم تجديد رابط لوحة الإدارة، ولم يعد الرابط القديم صالحاً' : 'تم إنشاء رابط لوحة الإدارة وتفعيله';
            $messageKey = 'msg_mgmt_link_generated';
            if ($this->settingModel->setMany($payload)) {
                $_SESSION['mgmt_link_once'] = [
                    'url' => absoluteUrl('mgmt/' . $token),
                    'expires' => time() + 600,
                ];
            } else {
                $payload = null;
            }
        } elseif ($action === 'enable' && $hasToken) {
            $payload = ['mgmt_link_enabled' => '1'];
            $note = 'تم تفعيل رابط لوحة الإدارة';
            $messageKey = 'msg_mgmt_link_enabled';
        } elseif ($action === 'disable') {
            $payload = ['mgmt_link_enabled' => '0'];
            $note = 'تم إيقاف رابط لوحة الإدارة';
            $messageKey = 'msg_mgmt_link_disabled';
        } elseif ($action === 'revoke') {
            $payload = ['mgmt_link_enabled' => '0', 'mgmt_link_token_hash' => ''];
            $note = 'تم إلغاء رابط لوحة الإدارة نهائياً';
            $messageKey = 'msg_mgmt_link_revoked';
        }

        if ($action !== 'generate') {
            unset($_SESSION['mgmt_link_once']);
        }
        if ($payload === null) {
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
            redirect(url('settings/index'));
            return;
        }
        if ($action !== 'generate' && !$this->settingModel->setMany($payload)) {
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
            redirect(url('settings/index'));
            return;
        }
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'settings',
                'action_type' => 'update',
                'item_id'     => 1,
                'item_name'   => 'رابط لوحة الإدارة',
                'note'        => $note,
            ]);
        }
        flash('settings_msg', t($messageKey));
        redirect(url('settings/index'));
    }

    /** تنظيف نطاقات البريد لبلاغات الباركود: فاضي أو * يعني أي بريد */
    private static function cleanEmailDomains(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '' || $raw === '*') {
            return '';
        }
        $domains = [];
        foreach (preg_split('/[\s,;]+/', mb_strtolower($raw)) ?: [] as $d) {
            $d = trim($d, " \t\n\r\0\x0B@.");
            if ($d === '*') {
                return '';
            }
            if ($d !== '' && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $d)) {
                $domains[] = $d;
            }
        }
        return implode(', ', array_values(array_unique($domains)));
    }

    /** حفظ إعدادات التشغيل والأمان: الصيانة/الجلسة/القفل/الإعلان (POST + CSRF) */
    public function suiteSave()
    {
        $this->requireSettingsEdit();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }

        $oldSettings = $this->settingModel->all();
        $announcementUntil = trim((string)($_POST['announcement_until'] ?? ''));
        if ($announcementUntil !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $announcementUntil)) {
            $announcementUntil = '';
        }

        $payload = [
            'maintenance_enabled'    => isset($_POST['maintenance_enabled']) ? '1' : '0',
            'maintenance_message_ar' => mb_substr(trim((string)($_POST['maintenance_message_ar'] ?? '')), 0, 1000),
            'maintenance_message_en' => mb_substr(trim((string)($_POST['maintenance_message_en'] ?? '')), 0, 1000),
            'session_idle_minutes'   => (string)max(0, min(1440, (int)($_POST['session_idle_minutes'] ?? 0))),
            'lockout_max_attempts'   => (string)max(0, min(50, (int)($_POST['lockout_max_attempts'] ?? 5))),
            'lockout_minutes'        => (string)max(1, min(1440, (int)($_POST['lockout_minutes'] ?? 15))),
            'announcement_enabled'   => isset($_POST['announcement_enabled']) ? '1' : '0',
            'announcement_text_ar'   => mb_substr(trim((string)($_POST['announcement_text_ar'] ?? '')), 0, 500),
            'announcement_text_en'   => mb_substr(trim((string)($_POST['announcement_text_en'] ?? '')), 0, 500),
            'announcement_until'     => $announcementUntil,
            'qr_verification_mode' => in_array((string)($_POST['qr_verification_mode'] ?? ''), ['whatsapp_demo', 'email', 'whatsapp_official'], true)
                ? (string)$_POST['qr_verification_mode'] : 'whatsapp_demo',
            'qr_allowed_email_domains' => self::cleanEmailDomains((string)($_POST['qr_allowed_email_domains'] ?? '')),
        ];

        if ($this->settingModel->setMany($payload)) {
            // بدء احتساب الخمول من لحظة التفعيل حتى لا يُطرد المستخدم فوراً
            $_SESSION['last_activity'] = time();
            if (class_exists('ActionLog')) {
                $boolMap = ['1' => 'مفعّل', '0' => 'معطّل'];
                ActionLog::recordDiff(
                    [
                        'module'      => 'settings',
                        'action_type' => 'update',
                        'item_id'     => 1,
                        'item_name'   => 'إعدادات التشغيل والأمان',
                    ],
                    $oldSettings,
                    $payload,
                    [
                        'maintenance_enabled'    => 'وضع الصيانة',
                        'maintenance_message_ar' => 'رسالة الصيانة (عربي)',
                        'maintenance_message_en' => 'رسالة الصيانة (إنجليزي)',
                        'session_idle_minutes'   => 'دقائق خمول الجلسة',
                        'lockout_max_attempts'   => 'محاولات قبل قفل الحساب',
                        'lockout_minutes'        => 'دقائق قفل الحساب',
                        'announcement_enabled'   => 'الإعلان العام',
                        'announcement_text_ar'   => 'نص الإعلان (عربي)',
                        'announcement_text_en'   => 'نص الإعلان (إنجليزي)',
                        'announcement_until'     => 'انتهاء الإعلان',
                        'qr_verification_mode' => 'طريقة تحقق بلاغات الباركود',
                        'qr_allowed_email_domains' => 'نطاقات بريد بلاغات الباركود',
                    ],
                    [
                        'maintenance_enabled'  => $boolMap,
                        'announcement_enabled' => $boolMap,
                    ]
                );
            }
            flash('settings_msg', t('msg_suite_saved'));
        } else {
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
        }

        redirect(url('settings/index'));
    }

    /** حفظ قواعد موافقة الحجوزات (POST + CSRF، تعديل الإعدادات) */
    public function bookingApprovalSave()
    {
        $this->requireSettingsEdit();
        if (!$this->canManageMgmtLink()) {
            flash('settings_msg', t('bookings_msg_approval_not_allowed'),
                'alert alert-danger');
            redirect(url('settings/index'));
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }
        $types = [];
        foreach ((array)($_POST['booking_approval_place_types'] ?? []) as $type) {
            $type = mb_strtolower(trim((string)$type));
            if (in_array($type, ['lab', 'classroom'], true)) {
                $types[$type] = $type;
            }
        }
        $oldSettings = $this->settingModel->all();
        $payload = [
            'booking_approval_enabled' => isset($_POST['booking_approval_enabled']) ? '1' : '0',
            'booking_approval_lecturer' => isset($_POST['booking_approval_lecturer']) ? '1' : '0',
            'booking_approval_weekend' => isset($_POST['booking_approval_weekend']) ? '1' : '0',
            'booking_approval_evening' => isset($_POST['booking_approval_evening']) ? '1' : '0',
            'booking_approval_evening_hour' => (string)max(0, min(23,
                (int)($_POST['booking_approval_evening_hour'] ?? 17))),
            'booking_approval_place_types' => implode(',', array_values($types)),
        ];
        if ($this->settingModel->setMany($payload)) {
            if (class_exists('ActionLog')) {
                $boolMap = ['1' => 'مفعّل', '0' => 'معطّل'];
                ActionLog::recordDiff(
                    ['module' => 'settings', 'action_type' => 'update',
                     'item_id' => 1, 'item_name' => 'موافقة طلبات الاستخدام'],
                    $oldSettings, $payload,
                    [
                        'booking_approval_enabled' => 'تفعيل موافقة طلبات الاستخدام',
                        'booking_approval_lecturer' => 'طلبات استخدام المحاضرين',
                        'booking_approval_weekend' => 'طلبات استخدام نهاية الأسبوع',
                        'booking_approval_evening' => 'طلبات الاستخدام المسائية',
                        'booking_approval_evening_hour' => 'بداية المساء',
                        'booking_approval_place_types' => 'أنواع الأماكن',
                    ],
                    [
                        'booking_approval_enabled' => $boolMap,
                        'booking_approval_lecturer' => $boolMap,
                        'booking_approval_weekend' => $boolMap,
                        'booking_approval_evening' => $boolMap,
                    ]
                );
            }
            flash('settings_msg', t('settings_booking_approval_saved'));
        } else {
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
        }
        redirect(url('settings/index'));
    }

    /** أقسام البلاغات ثابتة خمسة؛ الحفظ يثبّتها ويرفض أي إضافة/حذف. */
    public function departmentsSave()
    {
        $this->requireSettingsEdit();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }
        $departments = function_exists('defaultTicketDepartments')
            ? defaultTicketDepartments() : [];
        $oldSettings = $this->settingModel->all();
        $payload = ['ticket_departments' => json_encode($departments, JSON_UNESCAPED_UNICODE)];
        if ($this->settingModel->setMany($payload)) {
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module' => 'settings', 'action_type' => 'update', 'item_id' => 1,
                    'item_name' => 'أقسام البلاغات',
                    'note' => 'تثبيت أقسام الصيانة الخمسة: ' . implode('، ', array_column($departments, 'ar')),
                    'before_data' => ['الأقسام' => (string)($oldSettings['ticket_departments'] ?? '')],
                    'after_data' => ['الأقسام' => $payload['ticket_departments']],
                ]);
            }
            flash('settings_msg', t('msg_departments_saved'));
        } else {
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
        }
        redirect(url('settings/index'));
    }

    /** إضافة أو تعديل قالب بلاغ سريع (POST + CSRF + tickets.templates) */
    public function ticketTemplateSave()
    {
        $this->requireTicketTemplates();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }
        $id = (int)($_POST['template_id'] ?? 0);
        $department = trim((string)($_POST['department'] ?? ''));
        $validDepartment = false;
        foreach ((function_exists('ticketDepartments') ? ticketDepartments() : []) as $dept) {
            if (mb_strtolower((string)$dept['code']) === mb_strtolower($department)) {
                $department = (string)$dept['code'];
                $validDepartment = true;
                break;
            }
        }
        if (!$validDepartment && $id > 0 && $department !== '' && class_exists('TicketTemplate')) {
            // قسم حُذف/أُعيدت تسميته في الإعدادات: يبقى قالبُه قابلاً للتعديل بقسمه الحالي
            $existing = (new TicketTemplate())->find($id);
            if ($existing && mb_strtolower((string)$existing->department) === mb_strtolower($department)) {
                $department = (string)$existing->department;
                $validDepartment = true;
            }
        }
        $data = [
            'name_ar' => $_POST['name_ar'] ?? '',
            'name_en' => $_POST['name_en'] ?? '',
            'subject_ar' => $_POST['subject_ar'] ?? '',
            'subject_en' => $_POST['subject_en'] ?? '',
            'description_ar' => $_POST['description_ar'] ?? '',
            'description_en' => $_POST['description_en'] ?? '',
            'priority' => $_POST['priority'] ?? 'Medium',
            'department' => $validDepartment ? $department : '',
            'icon' => $_POST['icon'] ?? 'bi-tools',
            'sort_order' => $_POST['sort_order'] ?? 0,
            'is_enabled' => isset($_POST['is_enabled']),
            'show_in_qr' => isset($_POST['show_in_qr']),
        ];
        $saved = $validDepartment && class_exists('TicketTemplate')
            && (new TicketTemplate())->save($data, $id);
        if ($saved && class_exists('ActionLog')) {
            ActionLog::record([
                'module' => 'settings',
                'action_type' => $id > 0 ? 'update' : 'create',
                'item_id' => $id,
                'item_name' => 'قالب بلاغ سريع: ' . mb_substr(trim((string)$data['name_ar']), 0, 120),
                'note' => $id > 0 ? 'تم تعديل قالب البلاغ السريع' : 'تمت إضافة قالب بلاغ سريع',
            ]);
        }
        flash('settings_msg', t($saved ? 'ticket_templates_saved' : 'ticket_templates_save_error'),
            $saved ? 'alert alert-success' : 'alert alert-danger');
        redirect(url('settings/index') . '#ticket-templates');
    }

    /** تفعيل أو تعطيل قالب بلاغ سريع (POST + CSRF + tickets.templates) */
    public function ticketTemplateToggle()
    {
        $this->requireTicketTemplates();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }
        $id = (int)($_POST['template_id'] ?? 0);
        $enabled = (string)($_POST['enabled'] ?? '') === '1';
        $saved = class_exists('TicketTemplate')
            && (new TicketTemplate())->setEnabled($id, $enabled);
        if ($saved && class_exists('ActionLog')) {
            ActionLog::record([
                'module' => 'settings',
                'action_type' => 'update',
                'item_id' => $id,
                'item_name' => 'قالب بلاغ سريع',
                'note' => $enabled ? 'تم تفعيل قالب البلاغ السريع' : 'تم تعطيل قالب البلاغ السريع',
            ]);
        }
        flash('settings_msg', t($saved ? 'ticket_templates_saved' : 'ticket_templates_save_error'),
            $saved ? 'alert alert-success' : 'alert alert-danger');
        redirect(url('settings/index') . '#ticket-templates');
    }

    /** إضافة أو تعديل قالب وصف حل (POST + CSRF + tickets.templates) */
    public function solutionTemplateSave()
    {
        $this->requireTicketTemplates();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }
        $id = (int)($_POST['template_id'] ?? 0);
        $department = trim((string)($_POST['department'] ?? ''));
        $validDepartment = $department === '';
        foreach ((function_exists('ticketDepartments') ? ticketDepartments() : []) as $dept) {
            if (mb_strtolower((string)$dept['code']) === mb_strtolower($department)) {
                $department = (string)$dept['code'];
                $validDepartment = true;
                break;
            }
        }
        $data = [
            'name_ar' => $_POST['name_ar'] ?? '',
            'name_en' => $_POST['name_en'] ?? '',
            'body_ar' => $_POST['body_ar'] ?? '',
            'body_en' => $_POST['body_en'] ?? '',
            'department' => $validDepartment ? $department : '',
            'sort_order' => $_POST['sort_order'] ?? 0,
            'is_enabled' => isset($_POST['is_enabled']),
        ];
        $saved = $validDepartment && class_exists('SolutionTemplate')
            && (new SolutionTemplate())->save($data, $id);
        if ($saved && class_exists('ActionLog')) {
            ActionLog::record([
                'module' => 'settings',
                'action_type' => $id > 0 ? 'update' : 'create',
                'item_id' => $id,
                'item_name' => 'قالب وصف حل: ' . mb_substr(trim((string)$data['name_ar']), 0, 120),
                'note' => $id > 0 ? 'تم تعديل قالب وصف الحل' : 'تمت إضافة قالب وصف حل',
            ]);
        }
        flash('settings_msg', t($saved ? 'solution_templates_saved' : 'solution_templates_save_error'),
            $saved ? 'alert alert-success' : 'alert alert-danger');
        redirect(url('settings/index') . '#solution-templates');
    }

    /** تفعيل أو تعطيل قالب وصف حل (POST + CSRF + tickets.templates) */
    public function solutionTemplateToggle()
    {
        $this->requireTicketTemplates();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('settings/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('settings/index'));
        }
        $id = (int)($_POST['template_id'] ?? 0);
        $enabled = (string)($_POST['enabled'] ?? '') === '1';
        $saved = class_exists('SolutionTemplate')
            && (new SolutionTemplate())->setEnabled($id, $enabled);
        if ($saved && class_exists('ActionLog')) {
            ActionLog::record([
                'module' => 'settings',
                'action_type' => 'update',
                'item_id' => $id,
                'item_name' => 'قالب وصف حل',
                'note' => $enabled ? 'تم تفعيل قالب وصف الحل' : 'تم تعطيل قالب وصف الحل',
            ]);
        }
        flash('settings_msg', t($saved ? 'solution_templates_saved' : 'solution_templates_save_error'),
            $saved ? 'alert alert-success' : 'alert alert-danger');
        redirect(url('settings/index') . '#solution-templates');
    }

}
