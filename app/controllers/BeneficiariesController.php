<?php

/**
 * المستفيدون: اللي بلّغوا من باركود القاعة.
 * اسم ورقم واتساب/بريد بس — بدون حساب دخول وبدون أي صلاحية.
 */
class BeneficiariesController extends Controller
{
    private $beneficiaryModel;

    public function __construct()
    {
        $this->beneficiaryModel = new Beneficiary();
    }

    private function requireView(): void
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        $ok = function_exists('can') && (can('users.view') || (can('tickets.view') && can('classrooms.view')));
        if (!$ok) {
            if (function_exists('requireCan')) {
                requireCan('users.view', 'dashboard/index');
            }
            redirect('index.php?page=dashboard/index');
            exit;
        }
    }

    private function canManage(): bool
    {
        return function_exists('can') && can('users.edit');
    }

    private function requireManage(string $back): void
    {
        if (!$this->canManage()) {
            flash('beneficiaries_msg', t('beneficiaries_no_manage'), 'alert alert-danger');
            redirect('index.php?page=' . $back);
            exit;
        }
    }

    public function index(): void
    {
        $this->requireView();
        $search = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 120);
        $this->view('beneficiaries/index', [
            'beneficiaries' => $this->beneficiaryModel->getAll($search),
            'q' => $search,
            'can_manage' => $this->canManage(),
        ]);
    }

    public function show(): void
    {
        $this->requireView();
        $id = (int)($_GET['id'] ?? 0);
        $beneficiary = $id > 0 ? $this->beneficiaryModel->getWithStats($id) : null;
        if (!$beneficiary) {
            flash('beneficiaries_msg', t('beneficiaries_not_found'), 'alert alert-warning');
            redirect('index.php?page=beneficiaries/index');
            return;
        }
        $this->view('beneficiaries/show', [
            'beneficiary' => $beneficiary,
            'tickets' => $this->beneficiaryModel->ticketsFor($id),
            'can_manage' => $this->canManage(),
        ]);
    }

    public function update(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $back = 'beneficiaries/show&id=' . $id;
        $this->requireView();
        $this->requireManage($back);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=beneficiaries/index');
            return;
        }
        verify_csrf('index.php?page=' . $back);
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        if ($id <= 0 || !$this->beneficiaryModel->getById($id)) {
            flash('beneficiaries_msg', t('beneficiaries_not_found'), 'alert alert-warning');
            redirect('index.php?page=beneficiaries/index');
            return;
        }
        $this->beneficiaryModel->updateName($id, $name);
        flash('beneficiaries_msg', t('beneficiaries_saved'));
        redirect('index.php?page=' . $back);
    }

    public function toggleBlock(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $back = trim((string)($_POST['back'] ?? '')) === 'show'
            ? 'beneficiaries/show&id=' . $id
            : 'beneficiaries/index';
        $this->requireView();
        $this->requireManage($back);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=beneficiaries/index');
            return;
        }
        verify_csrf('index.php?page=' . $back);
        $beneficiary = $id > 0 ? $this->beneficiaryModel->getById($id) : null;
        if (!$beneficiary) {
            flash('beneficiaries_msg', t('beneficiaries_not_found'), 'alert alert-warning');
            redirect('index.php?page=beneficiaries/index');
            return;
        }
        $block = (int)($beneficiary->is_blocked ?? 0) !== 1;
        $this->beneficiaryModel->setBlocked($id, $block);
        flash('beneficiaries_msg', t($block ? 'beneficiaries_blocked_done' : 'beneficiaries_unblocked_done'));
        redirect('index.php?page=' . $back);
    }

    public function delete(): void
    {
        $this->requireView();
        $this->requireManage('beneficiaries/index');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=beneficiaries/index');
            return;
        }
        verify_csrf('index.php?page=beneficiaries/index');
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0 || !$this->beneficiaryModel->getById($id)) {
            flash('beneficiaries_msg', t('beneficiaries_not_found'), 'alert alert-warning');
            redirect('index.php?page=beneficiaries/index');
            return;
        }
        $this->beneficiaryModel->delete($id);
        flash('beneficiaries_msg', t('beneficiaries_deleted'));
        redirect('index.php?page=beneficiaries/index');
    }
}
