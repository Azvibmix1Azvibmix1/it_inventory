<?php

class HelpController extends Controller {
    // صفحة المساعدة حسب الدور: المحتوى يُفلتر بالصلاحيات داخل help_helper
    public function index() {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        $help = function_exists('helpPageData') ? helpPageData() : [
            'profile' => 'general', 'sections' => [], 'tasks' => [],
            'faqs' => [], 'tours' => [], 'contact' => ['org' => '', 'email' => ''],
            'can_open_ticket' => false,
        ];
        $this->view('help/index', [
            'title' => function_exists('t') ? t('help_title') : 'المساعدة',
            'help'  => $help,
        ]);
    }
}
