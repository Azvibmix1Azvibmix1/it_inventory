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

        $this->view('settings/index', [
            'settings'     => $settings,
            'alerts_count' => count($alerts),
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

            flash('settings_msg', 'تم حفظ إعدادات الإشعارات والتنبيهات بنجاح');
        } else {
            flash('settings_msg', 'حدث خطأ أثناء حفظ الإعدادات', 'alert alert-danger');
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
            flash('settings_msg', 'ملف NotificationCenter.php غير موجود في مجلد models', 'alert alert-danger');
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
}