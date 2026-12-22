<?php
/*
 * الكلاس الأساسي (Base Controller)
 * وظيفته: تحميل الموديلات والواجهات
 */

require_once (defined('APPROOT') ? APPROOT : dirname(__DIR__)) . '/helpers/session_helper.php';

class Controller {

    // دالة تحميل الموديل
    public function model($model){
        $path = (defined('APPROOT') ? APPROOT : dirname(__DIR__)) . '/models/' . $model . '.php';

        if (file_exists($path)) {
            require_once $path;
            return new $model();
        } else {
            throw new RuntimeException("Model file not found: {$path}");
        }
    }

    // دالة تحميل الواجهة (View)
    public function view($view, $data = []){
        $path = (defined('APPROOT') ? APPROOT : dirname(__DIR__)) . '/views/' . $view . '.php';

        if (file_exists($path)) {
            // نخلي البيانات متاحة داخل الملف كـ $data
            require $path;
        } else {
            throw new RuntimeException("View file not found: {$path}");
        }
    }

    /**
     * التأكد من أن المستخدم مسجل دخول
     * تستخدم داخل الكنترولر في __construct أو في دوال معيّنة
     */
    protected function requireLogin()
    {
        if (!function_exists('isLoggedIn')) {
            // احتياط لو helper ما انشحن لأي سبب
            throw new RuntimeException('Session helper is not loaded properly.');
        }

        if (!isLoggedIn()) {
            if (function_exists('flash')) {
                flash('auth_error', 'يرجى تسجيل الدخول أولاً');
            }
            if (function_exists('redirect')) {
                redirect(url('login'));
            } else {
                header('Location: ' . url('login'));
            }
            exit;
        }
    }

    /**
     * التأكد من أن المستخدم يملك أحد الأدوار المسموح بها
     * مثال: $this->requireRole(['super_admin', 'manager']);
     */
    protected function requireRole(array $roles)
    {
        // نضمن أنه مسجل قبل ما نتحقق من الدور
        $this->requireLogin();

        $userRole = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : null;

        if ($userRole === null || !in_array($userRole, $roles, true)) {
            if (function_exists('flash')) {
                flash('auth_error', 'ليست لديك صلاحية لدخول هذه الصفحة');
            }
            if (function_exists('redirect')) {
                redirect(url('dashboard/index'));
            } else {
                header('Location: ' . url('dashboard/index'));
            }
            exit;
        }
    }
}
