<?php

declare(strict_types=1);

namespace App\Modules\ErpHr\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpHr\Employees;
use App\Modules\ErpHr\Leaves;
use App\Modules\ErpHr\WorkDays;
use Core\Database\Connection;

class EmployeesController extends HrController
{
    private const PER_PAGE = 30;

    public function index(): void
    {
        $this->requirePermission('erp.hr.view');
        $filter     = isset(Employees::FILTERS[$this->query('filter')]) ? $this->query('filter') : '';
        $department = $this->queryId('department');
        $search     = $this->query('search');
        $pager      = $this->pager((int) Employees::query($filter, $search, $department)->totalRows(), self::PER_PAGE);

        $this->adminRender('modules/erp-hr/admin/employees', $pager + [
            'employees' => Employees::query($filter, $search, $department)->orderBy('erp_employees.name', 'ASC')->limitOffset(self::PER_PAGE, $pager['offset'])->get() ?: [],
            'filters'   => Employees::FILTERS, 'filter' => $filter, 'search' => $search, 'department' => $department,
        ], 'Employees', 'erp-hr.dashboard');
    }

    /** Choices for a select with data-ajax-url. "none=1" adds an empty one. */
    public function search(): void
    {
        $this->requirePermission('erp.hr.view');
        $rows    = Employees::query('', $this->query('q'))->orderBy('erp_employees.name', 'ASC')->limitOffset(20)->get() ?: [];
        $options = array_map(static fn(array $row): array => ['value' => $row['id'], 'label' => "{$row['name']} ({$row['number']})"], $rows);
        $this->json($this->query('none') === '1' && $this->query('q') === '' ? [['value' => '', 'label' => '- None -'], ...$options] : $options);
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.hr.view');
        $employee = $this->db('erp_employees')
            ->select('erp_employees.*, erp_departments.name AS department, m.name AS manager, users.email AS account')
            ->join('erp_departments', 'erp_departments.id = erp_employees.department_id', 'LEFT')
            ->join('erp_employees m', 'm.id = erp_employees.manager_id', 'LEFT')
            ->join('users', 'users.id = erp_employees.user_id', 'LEFT')
            ->where('erp_employees.id', $id)->whereNull('erp_employees.deleted_at')->get(1);
        if (!$employee) {
            $this->flash('error', 'This employee no longer exists.');
            $this->redirect($this->baseUrl . '/admin/erp/hr');
        }
        $year = (int) date('Y');

        $this->adminRender('modules/erp-hr/admin/employee', [
            'employee'    => $employee,
            'usualDays'   => WorkDays::usual(),
            'contracts'   => $this->db('erp_contracts')->where('employee_id', $id)->orderBy('starts_on', 'DESC')->get() ?: [],
            'year'        => $year,
            'quotas'      => Leaves::quotas($this->db('erp_leaves')->db, $id, $year),
            'adjustments' => $this->db('erp_leave_adjustments')->select('erp_leave_adjustments.*, erp_leave_types.name AS type')
                ->join('erp_leave_types', 'erp_leave_types.id = erp_leave_adjustments.type_id', 'INNER')
                ->where('erp_leave_adjustments.employee_id', $id)->where('erp_leave_adjustments.year', $year)->orderBy('erp_leave_adjustments.created_at', 'ASC')->get() ?: [],
            'leaves'      => Leaves::query()->where('erp_leaves.employee_id', $id)->orderBy('erp_leaves.starts_on', 'DESC')->limitOffset(20)->get() ?: [],
        ], $employee['name'], 'erp-hr.dashboard');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('erp.hr.manage');
        $employee = $id === '' ? [] : $this->find('erp_employees', $id);
        $manager  = isset($employee['manager_id']) ? $this->db('erp_employees')->select('id, name')->where('id', $employee['manager_id'])->get(1) : null;
        $value    = static fn(string $column): string => (string) ($employee[$column] ?? '');
        $users    = array_column($this->db('users')->select('id, name, email')->whereNull('deleted_at')->orderBy('name', 'ASC')->get() ?: [], null, 'id');

        $this->ask('/admin/erp/hr/' . ($id === '' ? 'store' : "employees/{$id}/update"), [
            'name'          => ['label' => 'Name', 'value' => $value('name'), 'col' => 'col-md-8', 'attrs' => ['maxlength' => 200, 'required' => true]],
            'joined_on'     => ['label' => 'First day', 'type' => 'date', 'value' => $value('joined_on') ?: date('Y-m-d'), 'col' => 'col-md-4', 'attrs' => ['required' => true]],
            'job_title'     => ['label' => 'Job title', 'value' => $value('job_title'), 'col' => 'col-md-6', 'attrs' => ['maxlength' => 120]],
            'department_id' => ['label' => 'Department', 'type' => 'select', 'value' => $value('department_id'), 'col' => 'col-md-6', 'options' => $this->options('erp_departments', '- None -', $value('department_id'))],
            'email'         => ['label' => 'Email', 'type' => 'email', 'value' => $value('email'), 'col' => 'col-md-6', 'attrs' => ['maxlength' => 180]],
            'phone'         => ['label' => 'Phone', 'value' => $value('phone'), 'col' => 'col-md-6', 'attrs' => ['maxlength' => 50]],
            'manager_id'    => ['label' => 'Reports to', 'type' => 'select', 'value' => $value('manager_id'), 'col' => 'col-md-6', 'ajax' => '/admin/erp/hr/search?none=1', 'options' => $manager ? [$manager['id'] => $manager['name']] : ['' => '- None -']],
            'user_id'       => ['label' => 'User account', 'type' => 'select', 'value' => $value('user_id'), 'col' => 'col-md-6', 'options' => ['' => '- None -'] + array_map(static fn(array $u): string => "{$u['name']} ({$u['email']})", $users), 'help' => 'For clocking in and asking for leave under My Time.'],
            'work_days'     => ['label' => 'Working days', 'type' => 'checks', 'value' => str_split($value('work_days') ?: ' '), 'options' => WorkDays::NAMES, 'help' => 'Tick none for the usual ones: ' . WorkDays::describe(WorkDays::usual()) . '.'],
            'notes'         => ['label' => 'Notes', 'type' => 'textarea', 'value' => $value('notes'), 'attrs' => ['maxlength' => 5000]],
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('erp.hr.manage', $id === '' ? 'erp.employee.create' : 'erp.employee.update', function (Connection $db) use ($id): array {
            $data = [
                'name' => $this->text('name', 200), 'joined_on' => $this->text('joined_on'), 'job_title' => $this->text('job_title', 120), 'department_id' => $this->pick('department_id'),
                'email' => strtolower($this->text('email', 180)), 'phone' => $this->text('phone', 50), 'manager_id' => $this->pick('manager_id'), 'user_id' => $this->pick('user_id'),
                'work_days' => WorkDays::parse($this->input->post('work_days', false)), 'notes' => $this->text('notes', 5000),
            ];
            $saved = Employees::save($db, $id ?: null, $data);

            return ['message' => "\"{$data['name']}\" saved.", 'id' => $saved, 'details' => ['name' => $data['name']]] + ($id === '' ? ['redirect' => "/admin/erp/hr/employees/{$saved}"] : []);
        });
    }

    public function delete(string $id): void
    {
        $this->act('erp.hr.manage', 'erp.employee.delete', static function (Connection $db) use ($id): array {
            $name = Employees::delete($db, $id, Auth::id());

            return ['message' => "\"{$name}\" moved to the trash.", 'id' => $id, 'details' => ['name' => $name], 'redirect' => '/admin/erp/hr'];
        });
    }

    /** Opening it is logged, because it shows personal data. */
    public function privateForm(string $id): void
    {
        $this->requirePermission('erp.hr.private');
        $private = Employees::openPrivate($this->find('erp_employees', $id));
        Auth::audit('erp.employee.private_view', $this->module, $id);
        $field = static fn(string $name, string $label, string $col, string $type = 'text'): array => [$name => [
            'label' => $label, 'type' => $type, 'value' => (string) $private[$name], 'col' => $col, 'attrs' => ['autocomplete' => 'off'] + ($type === 'date' ? [] : ['maxlength' => Employees::PRIVATE[$name]]),
            'help' => $private[$name] === null ? 'Saved, but this site does not have the key to read it. Type it again to replace it.' : '',
        ]];
        $this->ask("/admin/erp/hr/employees/{$id}/private", [
            ...$field('birth_date', 'Birth date', 'col-md-4', 'date'), ...$field('national_id', 'National ID (NIK in Indonesia)', 'col-md-4'), ...$field('tax_number', 'Tax number (NPWP in Indonesia)', 'col-md-4'),
            ...$field('address', 'Address', 'col-12', 'textarea'), ...$field('emergency_contact', 'Emergency contact', 'col-12'),
            ...$field('bank_name', 'Bank', 'col-md-4'), ...$field('bank_account', 'Account number', 'col-md-4'), ...$field('bank_holder', 'Account holder', 'col-md-4'),
        ]);
    }

    public function savePrivate(string $id): void
    {
        $this->act('erp.hr.private', 'erp.employee.private_update', function (Connection $db) use ($id): array {
            $data = ['birth_date' => $this->text('birth_date')];
            foreach (Employees::PRIVATE as $column => $max) {
                $data[$column] = $this->text($column, $max);
            }
            Employees::savePrivate($db, $id, $data);

            return ['message' => 'Private data saved.', 'id' => $id];
        });
    }

    public function leavingForm(string $id): void
    {
        $this->requirePermission('erp.hr.manage');
        $employee = $this->find('erp_employees', $id);
        $this->ask("/admin/erp/hr/employees/{$id}/leaving", [
            'left_on' => ['label' => 'Last day', 'type' => 'date', 'value' => $employee['left_on'] ?? date('Y-m-d'), 'col' => 'col-md-5', 'attrs' => ['required' => true, 'min' => $employee['joined_on']]],
            'reason'  => ['label' => 'Reason', 'value' => $employee['leaving_reason'], 'col' => 'col-md-7', 'attrs' => ['maxlength' => 255]],
        ], 'Save', 'The contract ends on the last day. The user account is not switched off; do that under Users.');
    }

    public function saveLeaving(string $id): void
    {
        $this->act('erp.hr.manage', 'erp.employee.leave', function (Connection $db) use ($id): array {
            $last = $this->text('left_on');
            Employees::leave($db, $id, $last, $this->text('reason'));

            return ['message' => 'Last day saved.', 'id' => $id, 'details' => ['left_on' => $last]];
        });
    }

    public function stay(string $id): void
    {
        $this->act('erp.hr.manage', 'erp.employee.stay', static function (Connection $db) use ($id): array {
            Employees::stay($db, $id);

            return ['message' => 'Working here again. Check the end of the contract.', 'id' => $id];
        });
    }
}
