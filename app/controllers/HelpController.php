<?php

class HelpController extends Controller {
    // عرض صفحة المساعدة
    public function index() {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        $this->view('help/index', [
            'title' => 'المساعدة'
        ]);
    }
}
