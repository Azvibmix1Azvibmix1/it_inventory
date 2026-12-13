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

class SettingsController extends Controller
{
    private $settingModel;

    public function __construct()
    {
        if (function_exists('requireCan')) {
            requireCan('settings.view', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('settings.view', 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        }

        $this->settingModel = new Setting();
    }

    public function index()
    {
        $settings = $this->settingModel->all();
        $alerts   = class_exists('NotificationCenter')
            ? (new NotificationCenter())->getActiveAlerts()
            : [];

        $backups = [];
        try {
            if (class_exists('Backup')) {
                $backups = Backup::listBackups();
            }
        } catch (Throwable $e) {
            $backups = [];
        }

        $this->view('settings/index', [
            'settings'     => $settings,
            'alerts_count' => count($alerts),
            'backups'      => $backups,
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
            redirect('index.php?page=settings/index');
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=settings/index');
        }

        // 1) حفظ نسخة من الإعدادات القديمة قبل التحديث
        $oldSettings = $this->settingModel->all();

        $payload = [
            'notifications_enabled' => isset($_POST['notifications_enabled']) ? '1' : '0',
            'notify_warranty'       => isset($_POST['notify_warranty']) ? '1' : '0',
            'warranty_days'         => (string)max(1, min(365, (int)($_POST['warranty_days'] ?? 30))),
            'notify_low_stock'      => isset($_POST['notify_low_stock']) ? '1' : '0',
            'notify_sla'            => isset($_POST['notify_sla']) ? '1' : '0',
            'sla_hours'             => (string)max(1, min(720, (int)($_POST['sla_hours'] ?? 24))),
            'notify_email_enabled'  => isset($_POST['notify_email_enabled']) ? '1' : '0',
            'notify_email_to'       => trim((string)($_POST['notify_email_to'] ?? '')),
        ];

        if ($this->settingModel->setMany($payload)) {
            // 2) تسجيل الفروقات بنظام (قبل / بعد) في سجل التدقيق
            if (class_exists('ActionLog')) {
                $boolMap = ['1' => 'مفعّل', '0' => 'مطفأ'];
                ActionLog::recordDiff(
                    [
                        'module'      => 'settings',
                        'action_type' => 'update',
                        'item_id'     => 1,
                        'item_name'   => 'إعدادات الإشعارات والتنبيهات',
                    ],
                    $oldSettings,
                    $payload,
                    [
                        'notifications_enabled' => 'تفعيل مركز الإشعارات',
                        'notify_warranty'       => 'تنبيه ضمان الأجهزة',
                        'warranty_days'         => 'أيام تنبيه الضمان',
                        'notify_low_stock'      => 'تنبيه نقص قطع الغيار',
                        'notify_sla'            => 'تنبيه SLA للتذاكر',
                        'sla_hours'             => 'ساعات SLA',
                        'notify_email_enabled'  => 'إرسال ملخص البريد',
                        'notify_email_to'       => 'البريد المستلم',
                    ],
                    [
                        'notifications_enabled' => $boolMap,
                        'notify_warranty'       => $boolMap,
                        'notify_low_stock'      => $boolMap,
                        'notify_sla'            => $boolMap,
                        'notify_email_enabled'  => $boolMap,
                    ]
                );
            }

            flash('settings_msg', t('msg_settings_saved'));
        } else {
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
        }

        redirect('index.php?page=settings/index');
    }

    public function testEmail()
    {
        if (function_exists('requireCan')) {
            requireCan('settings.edit', 'settings/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('settings.edit', 'settings/index');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=settings/index');
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=settings/index');
        }

        if (!class_exists('NotificationCenter')) {
            flash('settings_msg', t('msg_settings_center_missing'), 'alert alert-danger');
            redirect('index.php?page=settings/index');
            return;
        }

        $res = (new NotificationCenter())->sendEmailDigest(true);
        flash('settings_msg', $res['message'], $res['ok'] ? 'alert alert-success' : 'alert alert-warning');
        redirect('index.php?page=settings/index');
    }

    public function test_email()
    {
        $this->testEmail();
    }

    /** التحقق من صلاحية تعديل الإعدادات (إنشاء/تنزيل/حذف النسخ) */
    private function requireBackupEdit(): void
    {
        if (function_exists('requireCan')) {
            requireCan('settings.edit', 'settings/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('settings.edit', 'settings/index');
        }
    }

    /** إنشاء نسخة احتياطية الآن (POST + CSRF) */
    public function backupCreate()
    {
        $this->requireBackupEdit();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=settings/index');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=settings/index');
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

        redirect('index.php?page=settings/index');
    }

    /** تنزيل نسخة احتياطية (GET + صلاحية، اسم ملف مُتحقق منه) */
    public function backupDownload()
    {
        $this->requireBackupEdit();

        $name = basename((string)($_GET['file'] ?? ''));
        $path = class_exists('Backup') ? Backup::pathFor($name) : null;
        if ($path === null) {
            flash('settings_msg', t('msg_backup_not_found'), 'alert alert-danger');
            redirect('index.php?page=settings/index');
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
            redirect('index.php?page=settings/index');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=settings/index');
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

        redirect('index.php?page=settings/index');
    }

    /** حفظ إعدادات النسخ الاحتياطي: التلقائي وعدد النسخ المحفوظة (POST + CSRF) */
    public function backupSaveSettings()
    {
        $this->requireBackupEdit();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=settings/index');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=settings/index');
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
                    'note'        => 'التلقائي: ' . ($payload['backup_auto'] === '1' ? 'مفعّل' : 'مطفأ')
                        . '، عدد النسخ المحفوظة: ' . $payload['backup_keep'],
                ]);
            }
            flash('settings_msg', t('msg_backup_settings_saved'));
        } else {
            flash('settings_msg', t('msg_settings_save_error'), 'alert alert-danger');
        }

        redirect('index.php?page=settings/index');
    }
}
