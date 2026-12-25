<?php

declare(strict_types=1);

namespace App\Modules\ErpHr\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpHr\Attendance;
use App\Modules\ErpHr\Employees;
use App\Modules\ErpHr\WorkDays;
use Core\Database\Connection;

class AttendanceController extends HrController
{
    public function index(): void
    {
        $this->requirePermission('erp.hr.view');
        $date       = $this->day('date');
        $department = $this->queryId('department');
        $db         = $this->db('erp_employees')->db;
        $usual      = WorkDays::usual();
        $holidays   = WorkDays::holidays($db, $date, $date);
        $records    = array_column($this->db('erp_attendance')->where('work_date', $date)->get() ?: [], null, 'employee_id');
        $leaves     = array_column($this->db('erp_leaves')->select('erp_leaves.employee_id, erp_leaves.is_half, erp_leave_types.name')->join('erp_leave_types', 'erp_leave_types.id = erp_leaves.type_id', 'INNER')
            ->where('erp_leaves.status', 'approved')->where('erp_leaves.starts_on', $date, '<=')->where('erp_leaves.ends_on', $date, '>=')->get() ?: [], null, 'employee_id');

        $rows = [];
        foreach (Employees::during($db, $date, $date, $department) as $employee) {
            $rows[] = $employee + [
                'record' => $records[$employee['id']] ?? null, 'leave' => $leaves[$employee['id']] ?? null,
                'is_off' => WorkDays::between($date, $date, $employee['work_days'] ?: $usual, $holidays) === [],
            ];
        }
        $this->adminRender('modules/erp-hr/admin/attendance', [
            'rows' => $rows, 'date' => $date, 'holiday' => $holidays[$date] ?? '', 'department' => $department, 'departments' => $this->options('erp_departments', 'All departments'),
        ], 'Attendance', 'erp-hr.attendance');
    }

    public function form(string $employeeId): void
    {
        $this->requirePermission('erp.hr.attendance');
        $employee = $this->find('erp_employees', $employeeId);
        $date     = $this->day('date');
        $record   = $this->db('erp_attendance')->where('employee_id', $employeeId)->where('work_date', $date)->get(1) ?: [];
        $this->ask("/admin/erp/hr/attendance/{$employeeId}/save", ['date' => ['label' => 'Date', 'type' => 'date', 'value' => $date, 'attrs' => ['readonly' => true]]] + $this->fields($record), 'Save', $employee['name']);
    }

    public function save(string $employeeId): void
    {
        $this->act('erp.hr.attendance', 'erp.attendance.save', function (Connection $db) use ($employeeId): array {
            $date = $this->text('date');
            $data = $this->typed();
            Attendance::save($db, $employeeId, $date, $data);

            return ['message' => 'Attendance saved.', 'id' => $employeeId, 'details' => ['date' => $date] + $data];
        });
    }

    public function clear(string $employeeId): void
    {
        $this->act('erp.hr.attendance', 'erp.attendance.clear', function (Connection $db) use ($employeeId): array {
            $date = $this->text('date');
            \App\Modules\ErpCore\Period::checkDate($date);
            Attendance::clear($db, $employeeId, $date);

            return ['message' => 'Record removed.', 'id' => $employeeId, 'details' => ['date' => $date]];
        });
    }

    public function fillForm(): void
    {
        $this->requirePermission('erp.hr.attendance');
        $this->ask('/admin/erp/hr/attendance/fill', [
            'date'          => ['label' => 'Date', 'type' => 'date', 'value' => $this->day('date'), 'col' => 'col-md-6', 'attrs' => ['required' => true, 'max' => date('Y-m-d')]],
            'department_id' => ['label' => 'Department', 'type' => 'select', 'value' => $this->queryId('department'), 'col' => 'col-md-6', 'options' => $this->options('erp_departments', 'All departments')],
        ] + $this->fields([]), 'Save', 'Enters the same for everybody who works on this day and has no record or leave yet.');
    }

    public function fill(): void
    {
        $this->act('erp.hr.attendance', 'erp.attendance.fill', function (Connection $db): array {
            $date  = $this->text('date');
            $count = Attendance::fill($db, $date, (string) $this->pick('department_id'), $this->typed());

            return ['message' => $count === 0 ? 'Nobody is left without a record.' : "Entered for {$count}.", 'details' => ['date' => $date, 'count' => $count]];
        });
    }

    public function month(): void
    {
        $this->requirePermission('erp.hr.view');
        [$from, $to] = $this->range();
        $department  = $this->queryId('department');
        $this->adminRender('modules/erp-hr/admin/month', [
            'rows' => Attendance::summary($this->db('erp_employees')->db, $from, $to, $department), 'month' => substr($from, 0, 7),
            'department' => $department, 'departments' => $this->options('erp_departments', 'All departments'),
        ], 'Attendance by Month', 'erp-hr.attendance');
    }

    public function export(): void
    {
        $this->requirePermission('erp.hr.view');
        [$from, $to] = $this->range();
        Auth::audit('erp.attendance.export', $this->module, '', ['month' => substr($from, 0, 7)]);
        $rows = array_map(static fn(array $row): array => array_diff_key($row, ['id' => 1]), Attendance::summary($this->db('erp_employees')->db, $from, $to, $this->queryId('department')));
        $this->csv('attendance-' . substr($from, 0, 7), ['number', 'name', 'work_days', 'present', 'absent', 'paid_leave', 'unpaid_leave', 'missing', 'minutes'], $rows);
    }

    /** A date from the address, or today. */
    private function day(string $name): string
    {
        $date   = $this->query($name);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date && $date >= '1900-01-01' ? $date : date('Y-m-d');
    }

    /** First and last day of the month in the address. @return array{string, string} */
    private function range(): array
    {
        $month = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $this->query('month')) === 1 ? $this->query('month') : date('Y-m');

        return ["{$month}-01", date('Y-m-t', (int) strtotime("{$month}-01"))];
    }

    private function fields(array $record): array
    {
        $time = static fn(string $column): string => isset($record[$column]) ? substr($record[$column], 11, 5) : '';

        return [
            'status'        => ['label' => 'Was', 'type' => 'select', 'value' => $record['status'] ?? 'present', 'options' => Attendance::STATUSES],
            'clock_in'      => ['label' => 'From', 'type' => 'time', 'value' => $time('clock_in'), 'col' => 'col-md-4'],
            'clock_out'     => ['label' => 'To', 'type' => 'time', 'value' => $time('clock_out'), 'col' => 'col-md-4', 'help' => 'Earlier than "From" means the next day.'],
            'break_minutes' => ['label' => 'Break, in minutes', 'type' => 'number', 'value' => (string) ($record['break_minutes'] ?? 0), 'col' => 'col-md-4', 'attrs' => ['min' => 0, 'max' => 600]],
            'note'          => ['label' => 'Note', 'value' => $record['note'] ?? '', 'attrs' => ['maxlength' => 255]],
        ];
    }

    private function typed(): array
    {
        return ['status' => $this->text('status'), 'clock_in' => substr($this->text('clock_in'), 0, 5), 'clock_out' => substr($this->text('clock_out'), 0, 5), 'break_minutes' => min(1440, (int) $this->text('break_minutes')), 'note' => $this->text('note')];
    }
}
