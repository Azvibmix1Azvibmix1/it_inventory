<?php

class HelpController extends Controller {
    // عرض صفحة المساعدة
    public function index() {
        $this->view('help/index', [
            'title' => 'المساعدة'
        ]);
    }
}
