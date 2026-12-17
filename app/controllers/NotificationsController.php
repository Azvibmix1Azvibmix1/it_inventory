<?php

if (!class_exists('NotificationCenter') && defined('APPROOT') && is_file(APPROOT . '/models/NotificationCenter.php')) {
    require_once APPROOT . '/models/NotificationCenter.php';
}

class NotificationsController extends Controller
{
    public function __construct()
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
    }

    /** تعليم إشعار واحد كمقروء ثم التوجيه لرابطه أو الرجوع */
    public function markRead()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=dashboard/index');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=dashboard/index');
        }
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $key = trim((string)($_POST['alert_key'] ?? ''));
        if ($uid > 0 && $key !== '' && class_exists('NotificationCenter')) {
            (new NotificationCenter())->markRead($uid, $key);
        }
        $back = trim((string)($_POST['back'] ?? ''));
        // السماح فقط بروابط داخلية
        if ($back !== '' && ((function_exists('isInternalUrl') && isInternalUrl($back)) || str_starts_with($back, 'index.php?page='))) {
            redirect($back);
            return;
        }
        redirect('index.php?page=dashboard/index');
    }

    /** تعليم الكل كمقروء */
    public function markAllRead()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=dashboard/index');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=dashboard/index');
        }
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid > 0 && class_exists('NotificationCenter')) {
            (new NotificationCenter())->markAllRead($uid);
        }
        $back = trim((string)($_POST['back'] ?? ''));
        if ($back !== '' && ((function_exists('isInternalUrl') && isInternalUrl($back)) || str_starts_with($back, 'index.php?page='))) {
            redirect($back);
            return;
        }
        redirect('index.php?page=dashboard/index');
    }
}
