<?php

if (!class_exists('NotificationCenter') && defined('APPROOT') && is_file(APPROOT . '/models/NotificationCenter.php')) {
    require_once APPROOT . '/models/NotificationCenter.php';
}
if (!class_exists('WebPush') && defined('APPROOT') && is_file(APPROOT . '/models/WebPush.php')) {
    require_once APPROOT . '/models/WebPush.php';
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
            redirect(url('dashboard/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('dashboard/index'));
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
        redirect(url('dashboard/index'));
    }

    /** تعليم الكل كمقروء */
    public function markAllRead()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('dashboard/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('dashboard/index'));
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
        redirect(url('dashboard/index'));
    }

    /** رد JSON لطلبات إشعارات الجوال */
    private function json(array $data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** تحقق CSRF بصيغة JSON (لا تحويل HTML لطلب fetch) */
    private function guardPushPost(): int
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'error' => 'method'], 405);
        }
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            $this->json(['ok' => false, 'error' => 'login'], 401);
        }
        $sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
        $sentToken = (string)($_SERVER['HTTP_X_CSRF_TOKEN']
            ?? ($_POST['csrf_token'] ?? ''));
        if ($sessionToken === '' || $sentToken === ''
            || !hash_equals($sessionToken, $sentToken)) {
            $this->json(['ok' => false, 'error' => 'csrf'], 403);
        }
        return $uid;
    }

    private function jsonBody(): array
    {
        $raw = (string)file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    /**
     * المفتاح العام VAPID لتفعيل إشعارات هذا الجهاز.
     * يولّد المفاتيح خادمياً أول مرة؛ تعذّر التوليد = ميزة
     * غير متاحة بالواجهة والموقع يعمل عادياً.
     */
    public function pushKey()
    {
        $this->guardPushPost();
        $key = class_exists('WebPush') ? (new WebPush())->ensurePublicKey() : '';
        if ($key === '') {
            $this->json(['ok' => false, 'error' => 'unavailable'], 503);
        }
        $this->json(['ok' => true, 'public_key' => $key]);
    }

    /** حفظ اشتراك هذا الجهاز للمستخدم الحالي بموافقته */
    public function pushSubscribe()
    {
        $uid = $this->guardPushPost();
        $body = $this->jsonBody();
        $endpoint = trim((string)($body['endpoint'] ?? ''));
        $keys = is_array($body['keys'] ?? null) ? $body['keys'] : [];
        $ok = class_exists('WebPush') && (new WebPush())->subscribe(
            $uid, $endpoint,
            trim((string)($keys['p256dh'] ?? '')),
            trim((string)($keys['auth'] ?? '')),
            (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $this->json(['ok' => $ok], $ok ? 200 : 422);
    }

    /** إيقاف اشتراك هذا الجهاز */
    public function pushUnsubscribe()
    {
        $uid = $this->guardPushPost();
        $body = $this->jsonBody();
        $ok = class_exists('WebPush') && (new WebPush())->unsubscribe(
            $uid, trim((string)($body['endpoint'] ?? '')));
        $this->json(['ok' => $ok]);
    }
}
