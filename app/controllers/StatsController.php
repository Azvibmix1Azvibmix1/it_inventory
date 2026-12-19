<?php

/**
 * إحصائيات الاستخدام الداخلية: عدّادات مجمعة بس (مرات الدخول
 * وفتح أقسام الموقع باليوم)، بدون أسماء أو عناوين أو روابط.
 * نفس بوابة سجل الحركات: reports.actions.
 */
class StatsController extends Controller
{
    public function __construct()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.actions', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('reports.actions', 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        } elseif (function_exists('isLoggedIn') && !isLoggedIn()) {
            redirect(url('login'));
            exit;
        }
    }

    public function index()
    {
        $days = (int)($_GET['days'] ?? 7);
        if (!in_array($days, [1, 7, 30], true)) {
            $days = 7;
        }

        $summary = [
            'days' => $days, 'from' => '', 'to' => '',
            'logins' => 0, 'visits' => 0, 'sections' => [], 'daily' => [],
        ];
        $loggedInToday = 0;
        try {
            $stat = $this->model('UsageStat');
            $summary = $stat->summary($days);
            $loggedInToday = $stat->loggedInTodayCount();
        } catch (Throwable $e) {
            error_log('[StatsController] ' . $e->getMessage());
        }

        $this->view('stats/index', [
            'summary'         => $summary,
            'logged_in_today' => $loggedInToday,
        ]);
    }
}
