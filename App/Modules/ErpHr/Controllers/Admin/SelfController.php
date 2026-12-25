<?php

declare(strict_types=1);

namespace App\Modules\ErpHr\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpHr\Attendance;
use App\Modules\ErpHr\Employees;
use App\Modules\ErpHr\Leaves;
use Core\Database\Connection;

/** What employees do for themselves. Everything here concerns only the employee of the signed-in user. */
class SelfController extends HrController
{
    public function index(): void
    {
        $this->requirePermission('erp.hr.self');
        $employee = Employees::ofUser(Auth::id());
        $data     = ['employee' => $employee];
        if ($employee) {
            $id    = $employee['id'];
            $db    = $this->db('erp_employees')->db;
            $year  = (int) date('Y');
            $data += [
                'open'    => Attendance::open($db, $id),
                'today'   => $this->db('erp_attendance')->where('employee_id', $id)->where('work_date', date('Y-m-d'))->get(1) ?: null,
                'days'    => $this->db('erp_attendance')->where('employee_id', $id)->orderBy('work_date', 'DESC')->limitOffset(14)->get() ?: [],
                'summary' => Attendance::summary($db, date('Y-m-01'), date('Y-m-d'), '', $id)[0] ?? null,
                'quotas'  => Leaves::quotas($db, $id, $year), 'year' => $year,
                'leaves'  => Leaves::query()->where('erp_leaves.employee_id', $id)->orderBy('erp_leaves.starts_on', 'DESC')->limitOffset(20)->get() ?: [],
            ];
        }
        $this->adminRender('modules/erp-hr/admin/me', $data, 'My Time', 'erp-hr.me');
    }

    public function clock(): void
    {
        $this->act('erp.hr.self', 'erp.attendance.clock', function (Connection $db): array {
            $id  = $this->me();
            $way = Attendance::clock($db, $id);

            return ['message' => "Clocked {$way} at " . date('H:i') . '.', 'id' => $id, 'details' => ['clock' => $way]];
        });
    }

    public function leaveForm(): void
    {
        $this->requirePermission('erp.hr.self');
        $this->ask('/admin/erp/hr/me/leave', $this->leaveFields(), 'Ask for Leave');
    }

    public function requestLeave(): void
    {
        $this->act('erp.hr.self', 'erp.leave.request', fn(Connection $db): array => $this->saved(Leaves::request($db, $this->me(), $this->typedLeave(), Auth::id())));
    }

    public function cancelLeave(string $id): void
    {
        $this->act('erp.hr.self', 'erp.leave.cancel_own', function (Connection $db) use ($id): array {
            Leaves::cancel($db, $id, $this->me());

            return ['message' => 'Leave cancelled.', 'id' => $id];
        });
    }

    private function me(): string
    {
        return Employees::ofUser(Auth::id())['id'] ?? throw new \DomainException('Your user account belongs to no employee. Ask HR to link it.');
    }
}
