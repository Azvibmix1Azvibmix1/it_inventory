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

    /**
     * أرقام/بريد المستفيدين لجهات محددة بس: مسؤول القاعات
     * (بلاغات الباركود شغله)، مسؤول المستودعات والمكاتب،
     * المدير/المشرف، أو من عنده users.edit (قدرة إدارية).
     * مسؤول القسم معزول بقسمه داخل النموذج: ما يشوف إلا
     * مستفيدين لهم بلاغ بقسمه، وعدّهم وبلاغاتهم من قسمه بس
     * (مستفيدو باركود القاعات ما يظهرون لمسؤول المستودعات).
     * users.view وحدها ما تكفي (المدقق يشوف الحسابات، مو أرقام
     * المستفيدين)، والفني نطاقه own فما يشوف القائمة ولا
     * الأرقام، والمحاضر مستثنى.
     */
    private function canViewBeneficiaries(): bool
    {
        if (function_exists('isLecturer') && isLecturer()) {
            return false;
        }
        if ((function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('isManager') && isManager())
            || (function_exists('can') && can('users.edit'))) {
            return true;
        }
        if (function_exists('departmentScopeSection')
            && in_array(departmentScopeSection(), ['classrooms', 'warehouses_offices'], true)) {
            return true;
        }
        $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : (function_exists('currentRole')
                ? currentRole()
                : mb_strtolower(trim((string)($_SESSION['user_role'] ?? ''))));
        return in_array(mb_strtolower(trim((string)$role)), ['classrooms_manager', 'warehouses_offices_manager'], true);
    }

    private function requireView(): void
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        $ok = $this->canViewBeneficiaries();
        if (!$ok) {
            if (function_exists('requireCan')) {
                requireCan('users.edit', 'dashboard/index');
            }
            redirect(url('dashboard/index'));
            exit;
        }
    }

    private function canManage(): bool
    {
        return function_exists('can') && can('users.edit');
    }

    // إجراءات الإدارة تحت تتحقق بـgetWithStats المعزولة بقسم
    // مسؤول القسم، مو getById الخام، عشان ما يعدّل/يحظر/يحذف
    // مستفيد قسم ثاني بتخمين رقمه لو عنده users.edit.
    /** $backUrl رابط جاهز من url()، مو اسم مسار */
    private function requireManage(string $backUrl): void
    {
        if (!$this->canManage()) {
            flash('beneficiaries_msg', t('beneficiaries_no_manage'), 'alert alert-danger');
            redirect($backUrl);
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
            redirect(url('beneficiaries/index'));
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
        $back = url('beneficiaries/show', ['id' => $id]);
        $this->requireView();
        $this->requireManage($back);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('beneficiaries/index'));
            return;
        }
        verify_csrf($back);
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        if ($id <= 0 || !$this->beneficiaryModel->getWithStats($id)) {
            flash('beneficiaries_msg', t('beneficiaries_not_found'), 'alert alert-warning');
            redirect(url('beneficiaries/index'));
            return;
        }
        $this->beneficiaryModel->updateName($id, $name);
        flash('beneficiaries_msg', t('beneficiaries_saved'));
        redirect($back);
    }

    public function toggleBlock(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $back = trim((string)($_POST['back'] ?? '')) === 'show'
            ? url('beneficiaries/show', ['id' => $id])
            : url('beneficiaries/index');
        $this->requireView();
        $this->requireManage($back);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('beneficiaries/index'));
            return;
        }
        verify_csrf($back);
        $beneficiary = $id > 0 ? $this->beneficiaryModel->getWithStats($id) : null;
        if (!$beneficiary) {
            flash('beneficiaries_msg', t('beneficiaries_not_found'), 'alert alert-warning');
            redirect(url('beneficiaries/index'));
            return;
        }
        $block = (int)($beneficiary->is_blocked ?? 0) !== 1;
        $this->beneficiaryModel->setBlocked($id, $block);
        flash('beneficiaries_msg', t($block ? 'beneficiaries_blocked_done' : 'beneficiaries_unblocked_done'));
        redirect($back);
    }

    public function delete(): void
    {
        $this->requireView();
        $this->requireManage(url('beneficiaries/index'));
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('beneficiaries/index'));
            return;
        }
        verify_csrf(url('beneficiaries/index'));
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0 || !$this->beneficiaryModel->getWithStats($id)) {
            flash('beneficiaries_msg', t('beneficiaries_not_found'), 'alert alert-warning');
            redirect(url('beneficiaries/index'));
            return;
        }
        $this->beneficiaryModel->delete($id);
        flash('beneficiaries_msg', t('beneficiaries_deleted'));
        redirect(url('beneficiaries/index'));
    }
}
