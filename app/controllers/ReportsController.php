<?php

class ReportsController extends Controller {
    // عرض التقارير
    public function index() {
        // يمكنك لاحقاً إضافة منطق جلب البيانات هنا
        $this->view('reports/index', [
            'title' => 'التقارير'
        ]);
    }
}
