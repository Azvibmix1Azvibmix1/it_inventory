<?php
// app/controllers/PartsController.php
require_once APPROOT . '/models/Part.php';
require_once APPROOT . '/models/Location.php';

class PartsController {
    private $partModel;
    private $locationModel;

    public function __construct(){
        if (function_exists('requireCan')) { requireCan('spare_parts.view', 'dashboard/index'); } elseif(!isLoggedIn()){ redirect(url('login')); }
        $this->partModel = new Part();
        $this->locationModel = new Location();
    }

    public function index(){
        $parts = $this->partModel->getAll();
        $data = ['parts' => $parts];
        require_once APPROOT . '/views/parts/index.php';
    }

    public function add(){
        if (function_exists('requireCan')) { requireCan('spare_parts.create', 'spareparts/index'); }
        if($_SERVER['REQUEST_METHOD'] == 'POST'){
            if (function_exists('verify_csrf')) { verify_csrf(url('spareparts/index')); }
            
            $data = [
                'name' => trim($_POST['name']),
                'category' => trim($_POST['category']),
                'quantity' => (int)$_POST['quantity'],
                'min_stock' => (int)$_POST['min_stock'],
                'location_id' => !empty($_POST['location_id']) ? $_POST['location_id'] : NULL,
                'description' => trim($_POST['description'])
            ];

            if($this->partModel->add($data)){
                flash('part_msg', t('msg_part_added_simple'));
                redirect(url('spareparts/index'));
            }
        } else {
            // نحتاج المواقع لتحديد مكان التخزين
            $locations = $this->locationModel->getAll(); 
            $data = ['locations' => $locations];
            require_once APPROOT . '/views/parts/add.php';
        }
    }
    
    // دالة سريعة لتحديث الكمية
    public function update_stock(){
        if (function_exists('requireCan')) { requireCan('spare_parts.adjust', 'spareparts/index'); }
        if($_SERVER['REQUEST_METHOD'] == 'POST'){
             if (function_exists('verify_csrf')) { verify_csrf(url('spareparts/index')); }
             $id = (int)($_POST['id'] ?? 0);
             $qty = $_POST['quantity'];
             $this->partModel->updateQuantity($id, $qty);
             redirect(url('spareparts/index'));
        }
    }
}
?>
