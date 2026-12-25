<?php

declare(strict_types=1);

namespace App\Modules\ErpHr\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpHr\Leaves;
use Core\Database\Connection;
use Core\Model;

class LeaveController extends HrController
{
    private const PER_PAGE = 30;
    private const FILTERS  = ['' => 'All', 'pending' => 'Waiting for approval', 'now' => 'On leave today', 'next' => 'Coming up'];

    public function index(): void
    {
        $this->requirePermission('erp.hr.view');
        $filter = isset(self::FILTERS[$this->query('filter')]) ? $this->query('filter') : '';
        $search = $this->query('search');
        $pager  = $this->pager((int) $this->leaves($filter, $search)->totalRows(), self::PER_PAGE);

        $this->adminRender('modules/erp-hr/admin/leaves', $pager + [
            'leaves'  => $this->leaves($filter, $search)->orderBy('erp_leaves.starts_on', $filter === 'next' ? 'ASC' : 'DESC')->limitOffset(self::PER_PAGE, $pager['offset'])->get() ?: [],
            'filters' => self::FILTERS, 'filter' => $filter, 'search' => $search,
        ], 'Leave', 'erp-hr.leave');
    }

    public function form(): void
    {
        $this->requirePermission('erp.hr.leave');
        $employee = $this->queryId('employee');
        $chosen   = $employee === '' ? null : $this->find('erp_employees', $employee);
        $this->ask('/admin/erp/hr/leave/store', [
            'employee_id' => ['label' => 'Employee', 'type' => 'select', 'value' => $employee, 'ajax' => '/admin/erp/hr/search', 'options' => $chosen ? [$employee => $chosen['name']] : ['' => 'Choose an employee']],
        ] + $this->leaveFields());
    }

    public function store(): void
    {
        $this->act('erp.hr.leave', 'erp.leave.create', function (Connection $db): array {
            $employee = $this->pick('employee_id') ?? throw new \DomainException('Choose an employee.');

            return $this->saved(Leaves::request($db, $employee, $this->typedLeave(), Auth::id()));
        });
    }

    public function cancel(string $id): void
    {
        $this->act('erp.hr.leave', 'erp.leave.cancel', static function (Connection $db) use ($id): array {
            $end = Leaves::cancel($db, $id);

            return ['message' => $end === null ? 'Leave cancelled.' : "The days up to {$end} are already paid, so the leave now ends then.", 'id' => $id];
        });
    }

    public function quotaForm(string $id): void
    {
        $this->requirePermission('erp.hr.leave');
        $employee = $this->find('erp_employees', $id);
        $this->ask("/admin/erp/hr/employees/{$id}/quota", [
            'type_id' => ['label' => 'Type', 'type' => 'select', 'options' => array_column($this->db('erp_leave_types')->select('id, name')->whereNull('deleted_at')->whereNotNull('days_per_year')->orderBy('name', 'ASC')->get() ?: [], 'name', 'id')],
            'year'    => ['label' => 'Year', 'type' => 'number', 'value' => date('Y'), 'col' => 'col-md-6', 'attrs' => ['min' => 2000, 'max' => 2100, 'required' => true]],
            'days'    => ['label' => 'Days to add', 'col' => 'col-md-6', 'attrs' => ['required' => true, 'maxlength' => 6], 'help' => 'With a minus in front to take days away.'],
            'reason'  => ['label' => 'Reason', 'attrs' => ['required' => true, 'maxlength' => 255], 'help' => 'For example: carried over from last year, or started in July.'],
        ], 'Save', $employee['name']);
    }

    public function saveQuota(string $id): void
    {
        $this->act('erp.hr.leave', 'erp.leave.adjust', function (Connection $db) use ($id): array {
            $days = $this->text('days', 6);
            $year = (int) $this->text('year');
            Leaves::adjust($db, $id, (string) $this->pick('type_id'), $year, $days, $this->text('reason'));

            return ['message' => 'Quota changed.', 'id' => $id, 'details' => ['year' => $year, 'days' => $days]];
        });
    }

    private function leaves(string $filter, string $search): Model
    {
        $today = date('Y-m-d');
        $query = Leaves::query();
        match ($filter) {
            'pending' => $query->where('erp_leaves.status', 'pending'),
            'now'     => $query->where('erp_leaves.status', 'approved')->where('erp_leaves.starts_on', $today, '<=')->where('erp_leaves.ends_on', $today, '>='),
            'next'    => $query->where('erp_leaves.status', 'approved')->where('erp_leaves.starts_on', $today, '>'),
            default   => null,
        };
        if ($search !== '') {
            $query->whereRaw("CONCAT_WS(' ', erp_employees.number, erp_employees.name, erp_leave_types.name) ILIKE :search", [':search' => '%' . addcslashes($search, '%_\\') . '%']);
        }

        return $query;
    }
}
