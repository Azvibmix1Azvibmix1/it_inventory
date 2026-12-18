<?php
require_once '../app/models/Location.php';

class LocationsController {
    private $locationModel;

    public function __construct(){
        if (function_exists('requireCan')) { requireCan('locations.view', 'dashboard/index'); } elseif(!isLoggedIn()){ redirect('index.php?page=login'); }
        $this->locationModel = new Location();
    }

    public function index(){
        // نحتاج الفروع الرئيسية للعرض الهرمي
        $main_locations = $this->locationModel->getMainLocations();
        
        // ونحتاج كل المواقع عشان قائمة "اختر الأب" عند الإضافة
        $all_locations = $this->locationModel->getAll();

        $data = [
            'main_locations' => $main_locations,
            'all_locations'  => $all_locations
        ];
        
        require_once APPROOT . '/views/locations/index.php';
    }

    public function add(){
        if (function_exists('requireCan')) { requireCan('locations.create', 'locations/index'); }
        if($_SERVER['REQUEST_METHOD'] == 'POST'){
            if (function_exists('verify_csrf')) { verify_csrf('index.php?page=locations'); }
            
            $data = [
                'name_ar' => trim($_POST['name_ar']),
                'name_en' => trim($_POST['name_en']),
                'type'    => trim($_POST['type']),
                // إذا القيمة فارغة نرسل NULL
                'parent_id' => !empty($_POST['parent_id']) ? $_POST['parent_id'] : NULL
            ];

            if($this->locationModel->add($data)){
                flash('location_msg', t('msg_location_added_tree'));
                redirect('index.php?page=locations');
            }
        } else {
            redirect('index.php?page=locations');
        }
    }

    public function delete(){
        if (function_exists('requireCan')) { requireCan('locations.delete', 'locations/index'); } elseif(($_SESSION['user_role'] ?? '') != 'admin'){ redirect('index.php?page=locations'); }
        if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['id'])){
            if (function_exists('verify_csrf')) { verify_csrf('index.php?page=locations'); }
            if($this->locationModel->delete((int)$_POST['id'])){
                flash('location_msg', t('msg_deleted'));
                redirect('index.php?page=locations');
            }
        }
    }
}
?>