<?php

/** تقويم توفر الفريق: إجازات ومناوبات يديرها المدير أو المدير المباشر. */
class AvailabilityController extends Controller
{
    private $model;
    private int $uid = 0;
    private string $role = 'user';

    public function __construct()
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        } elseif (!isLoggedIn()) {
            redirect(url('login'));
            exit;
        }
        if (function_exists('isLecturer') && isLecturer()) {
            flash('access_denied', t('msg_availability_no_perm'), 'alert alert-danger');
            redirect(url('dashboard/index'));
            exit;
        }
        if (function_exists('can') && !can('tickets.view')
            && !$this->isAllManager()) {
            flash('access_denied', t('msg_availability_no_perm'), 'alert alert-danger');
            redirect(url('dashboard/index'));
            exit;
        }
        $this->uid = (int)($_SESSION['user_id'] ?? 0);
        $this->role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : mb_strtolower(trim((string)($_SESSION['user_role'] ?? 'user')));
        $this->model = $this->model('EmployeeAvailability');
    }

    private function isAllManager(): bool
    {
        return (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('isManager') && isManager());
    }

    private function visibleEmployees(): array
    {
        return $this->model->visibleEmployees($this->uid, $this->role, $this->isAllManager());
    }

    private function employeeById(array $employees, int $id): ?object
    {
        foreach ($employees as $employee) {
            if ((int)$employee->id === $id) return $employee;
        }
        return null;
    }

    private function recordLog(string $action, string $name, string $note): void
    {
        try {
            if (!class_exists('ActionLog') && defined('APPROOT')
                && is_file(APPROOT . '/models/ActionLog.php')) {
                require_once APPROOT . '/models/ActionLog.php';
            }
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module' => 'users',
                    'action_type' => $action,
                    'item_id' => 0,
                    'item_name' => $name,
                    'note' => $note,
                ]);
            }
        } catch (Throwable $e) {
        }
    }

    public function index()
    {
        $employees = $this->visibleEmployees();
        $employeeIds = array_map(fn($u) => (int)$u->id, $employees);
        $today = EmployeeAvailability::todayRiyadh();
        $rangeEnd = (new DateTimeImmutable($today))->modify('+30 days')->format('Y-m-d');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (function_exists('verify_csrf')) {
                verify_csrf(url('availability/index'));
            }
            $action = (string)($_POST['action'] ?? 'save');
            if ($action === 'delete') {
                $entry = $this->model->find((int)($_POST['id'] ?? 0));
                $employee = $entry ? $this->employeeById($employees, (int)$entry->user_id) : null;
                if (!$entry || !$employee
                    || !$this->model->canManageEmployee($this->uid, $this->isAllManager(), $employee)) {
                    flash('availability_msg', t('msg_availability_no_perm'), 'alert alert-danger');
                } elseif ($this->model->delete((int)$entry->id)) {
                    $this->recordLog('update', 'توفر الموظف: ' . (string)$entry->user_name,
                        'حذف ' . ((string)$entry->type === 'leave' ? 'إجازة' : 'مناوبة')
                        . ' ' . $entry->start_date . ' إلى ' . $entry->end_date);
                    flash('availability_msg', t('msg_availability_deleted'));
                } else {
                    flash('availability_msg', t('msg_availability_save_error'), 'alert alert-danger');
                }
                redirect(url('availability/index'));
                exit;
            }

            $employee = $this->employeeById($employees, (int)($_POST['user_id'] ?? 0));
            $data = [
                'user_id' => (int)($_POST['user_id'] ?? 0),
                'type' => (string)($_POST['type'] ?? ''),
                'start_date' => (string)($_POST['start_date'] ?? ''),
                'end_date' => (string)($_POST['end_date'] ?? ''),
                'note' => (string)($_POST['note'] ?? ''),
            ];
            if (!$employee
                || !$this->model->canManageEmployee($this->uid, $this->isAllManager(), $employee)) {
                flash('availability_msg', t('msg_availability_no_perm'), 'alert alert-danger');
            } elseif (EmployeeAvailability::clean($data) === null) {
                flash('availability_msg', t('msg_availability_invalid'), 'alert alert-danger');
            } elseif ($this->model->entriesForUsers(
                    [(int)$employee->id], $data['start_date'], $data['end_date']) !== []) {
                flash('availability_msg', t('msg_availability_overlap'), 'alert alert-danger');
            } elseif ($this->model->save($data, $this->uid)) {
                $this->recordLog('create', 'توفر الموظف: ' . (string)$employee->name,
                    ($data['type'] === 'leave' ? 'إجازة' : 'مناوبة')
                    . ' ' . $data['start_date'] . ' إلى ' . $data['end_date']);
                flash('availability_msg', t('msg_availability_saved'));
            } else {
                flash('availability_msg', t('msg_availability_save_error'), 'alert alert-danger');
            }
            redirect(url('availability/index'));
            exit;
        }

        $entries = $this->model->entriesForUsers($employeeIds, $today, $rangeEnd);
        $todayByUser = $this->model->todayForUsers($employeeIds, $today);
        $manageable = array_values(array_filter($employees, fn($employee) =>
            $this->model->canManageEmployee($this->uid, $this->isAllManager(), $employee)));

        $this->view('availability/index', [
            'title' => t('availability_title'),
            'employees' => $employees,
            'manageable' => $manageable,
            'entries' => $entries,
            'today_by_user' => $todayByUser,
            'today' => $today,
            'range_end' => $rangeEnd,
            'can_manage' => $manageable !== [],
        ]);
    }
}
