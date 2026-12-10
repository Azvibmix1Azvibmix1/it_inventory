<?php

class ActionsController extends Controller
{
    private $actionModel;

    public function __construct()
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        } elseif (function_exists('isLoggedIn') && !isLoggedIn()) {
            redirect('index.php?page=login');
            exit;
        }

        $this->actionModel = $this->model('ActionLog');
    }

    public function index()
    {
        $role          = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'employee');
        $currentUserId = (int)($_SESSION['user_id'] ?? 0);

        $filters = [
            'module'      => trim((string)($_GET['module'] ?? '')),
            'action_type' => trim((string)($_GET['action_type'] ?? '')),
            'user_id'     => trim((string)($_GET['user_id'] ?? '')),
            'date_from'   => trim((string)($_GET['date_from'] ?? '')),
            'date_to'     => trim((string)($_GET['date_to'] ?? '')),
            'q'           => trim((string)($_GET['q'] ?? '')),
        ];

        $actions = $this->actionModel->getFilteredActions($filters, $role, $currentUserId);
        $users   = $this->actionModel->getUsersForFilter();

        $this->view('actions/index', [
            'actions' => $actions,
            'filters' => $filters,
            'users'   => $users,
            'role'    => $role,
        ]);
    }
}