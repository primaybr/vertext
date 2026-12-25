<?php

declare(strict_types=1);

namespace App\Modules\ErpHr;

use App\Modules\ErpCore\Approvals;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/** Days off: requests, their approval, and what is left of the yearly quota. */
final class Leaves
{
    public const APPROVAL = 'leave';
    public const STATUSES = ['pending' => 'Waiting for approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    /**
     * Ask for leave. Types that need no approval are approved at once.
     *
     * @param  array{type_id: string, starts_on: string, ends_on: string, is_half: bool, reason: string} $data
     * @return array{id: string, status: string, days: string}
     * @throws \DomainException The message is meant for the user
     */
    public static function request(Connection $db, string $employeeId, array $data, ?string $userId): array
    {
        $employee = Employees::lock($db, $employeeId); // so two requests cannot use the same days
        $type     = Model::on($db, 'erp_leave_types')->where('id', $data['type_id'])->whereNull('deleted_at')->get(1);
        if (!$type) {
            throw new \DomainException('Choose the type of leave.');
        }
        $from = Period::checkDate($data['starts_on']);
        $to   = Period::checkDate($data['ends_on']);
        if ($to < $from) {
            throw new \DomainException('The leave cannot end before it starts.');
        }
        if ($from->modify('+1 year') < $to) {
            throw new \DomainException('Enter at most one year at a time.');
        }
        Employees::assertEmployed($employee, $data['starts_on'], $data['ends_on']);
        Employees::assertUnpaid($employee, 'closed_until', $data['starts_on']);
        if (self::on($db, $employeeId, $data['starts_on'], $data['ends_on'], ['pending', 'approved'])) {
            throw new \DomainException('There is already leave on these days.');
        }

        $days = (string) count(self::workDays($db, $employee, $data));
        if ($days === '0') {
            throw new \DomainException('There is no working day in this time.');
        }
        if ($data['is_half']) {
            if ($data['starts_on'] !== $data['ends_on']) {
                throw new \DomainException('Half a day starts and ends on the same date.');
            }
            $days = '0.5';
        }
        self::assertNotPresent($db, $employee, $data);
        if ($type['days_per_year'] !== null) {
            $year = $from->format('Y');
            if ($to->format('Y') !== $year) {
                throw new \DomainException("The quota of \"{$type['name']}\" counts per year. Enter the days of each year on their own.");
            }
            $left = self::quotas($db, $employeeId, (int) $year)[$type['id']]['left'];
            if (bccomp($days, $left, 1) > 0) {
                throw new \DomainException("Only " . self::number($left) . " days of \"{$type['name']}\" are left in {$year}, and this takes " . self::number($days) . '.');
            }
        }

        $status = $type['needs_approval'] ? 'pending' : 'approved';
        $id     = (string) Model::on($db, 'erp_leaves')->save(['employee_id' => $employeeId, 'type_id' => $type['id'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
            'is_half' => $data['is_half'] ? 1 : 0, 'days' => $days, 'reason' => $data['reason'], 'status' => $status]);
        if ($status === 'pending') {
            $dates = $data['starts_on'] === $data['ends_on'] ? $data['starts_on'] : "{$data['starts_on']} to {$data['ends_on']}";
            Approvals::request($db, self::APPROVAL, ['document_id' => $id, 'title' => mb_substr("{$type['name']}: {$employee['name']}", 0, 120) . ", {$dates}, " . self::number($days) . ((float) $days <= 1 ? ' day' : ' days'),
                'url' => "/admin/erp/hr/employees/{$employeeId}"], $userId);
        }

        return ['id' => $id, 'status' => $status, 'days' => $days];
    }

    /** Called by Approvals within the transaction of the decision. */
    public static function approvalDecided(Connection $db, array $approval, bool $approved): void
    {
        $leave = Model::on($db, 'erp_leaves')->where('id', $approval['document_id'])->get(1) ?: throw new \DomainException('This leave no longer exists.');
        $employee = Employees::lock($db, $leave['employee_id']);
        if ($approved) {
            Employees::assertUnpaid($employee, 'closed_until', $leave['starts_on']);
            self::assertNotPresent($db, $employee, $leave);
        }
        Tx::advance($db, 'erp_leaves', $leave['id'], 'pending', $approved ? 'approved' : 'rejected');
    }

    /**
     * Take back a request, or leave that was approved. Days that are already paid stay.
     *
     * @param  ?string $ownerId Employee who does it for themselves: only their own, and only before it starts
     * @return ?string The new last day, when a part of it was already paid
     */
    public static function cancel(Connection $db, string $id, ?string $ownerId = null): ?string
    {
        $leave = Model::on($db, 'erp_leaves')->where('id', $id)->get(1);
        if (!$leave || ($ownerId !== null && $leave['employee_id'] !== $ownerId)) {
            throw new \DomainException('This leave no longer exists.');
        }
        $employee = Employees::lock($db, $leave['employee_id']);
        if (!in_array($leave['status'], ['pending', 'approved'], true)) {
            throw new \DomainException('This leave is already ' . $leave['status'] . '.');
        }
        if ($ownerId !== null && $leave['status'] === 'approved' && $leave['starts_on'] <= date('Y-m-d')) {
            throw new \DomainException('This leave has already started. Ask HR to change it.');
        }
        $closed = $employee['closed_until'];
        if ($leave['status'] === 'approved' && $closed !== null && $leave['starts_on'] <= $closed) {
            Employees::assertUnpaid($employee, 'closed_until', $leave['ends_on']);
            $days = count(self::workDays($db, $employee, ['ends_on' => $closed] + $leave));
            if ($days > 0) {
                Model::on($db, 'erp_leaves')->where('id', $id)->update(['ends_on' => $closed, 'days' => (string) $days]);
                return $closed;
            }
        }
        Approvals::withdraw($db, self::APPROVAL, $id);
        Tx::advance($db, 'erp_leaves', $id, $leave['status'], 'cancelled');

        return null;
    }

    /** Give or take days of a year's quota, for example for days carried over. */
    public static function adjust(Connection $db, string $employeeId, string $typeId, int $year, string $days, string $reason): void
    {
        Employees::lock($db, $employeeId);
        if (preg_match('/^-?\d{1,3}(?:[.,][05])?$/D', $days) !== 1 || bccomp($days = str_replace(',', '.', $days), '0', 1) === 0) {
            throw new \DomainException('Enter whole or half days, such as 3 or -0.5.');
        }
        if ($year < 2000 || $year > 2100) {
            throw new \DomainException('Enter a year between 2000 and 2100.');
        }
        if ($reason === '') {
            throw new \DomainException('Say why the quota changes.');
        }
        $quota = self::quotas($db, $employeeId, $year)[$typeId] ?? throw new \DomainException('Choose a type of leave with a quota.');
        if (bccomp(bcadd($quota['left'], $days, 1), '0', 1) < 0) {
            throw new \DomainException('More days than this are already taken or asked for.');
        }
        Model::on($db, 'erp_leave_adjustments')->save(['employee_id' => $employeeId, 'type_id' => $typeId, 'year' => $year, 'days' => $days, 'reason' => $reason]);
    }

    /**
     * The types with a quota, and what is left of it.
     *
     * @return array<string, array{name: string, quota: string, taken: string, pending: string, left: string}> By type
     */
    public static function quotas(Connection $db, string $employeeId, int $year): array
    {
        $db->query("SELECT t.id, t.name,
                        t.days_per_year + COALESCE((SELECT SUM(a.days) FROM erp_leave_adjustments a WHERE a.type_id = t.id AND a.employee_id = :e1 AND a.year = :y1), 0) AS quota,
                        COALESCE(SUM(l.days) FILTER (WHERE l.status = 'approved'), 0) AS taken, COALESCE(SUM(l.days) FILTER (WHERE l.status = 'pending'), 0) AS pending
                    FROM erp_leave_types t
                    LEFT JOIN erp_leaves l ON l.type_id = t.id AND l.employee_id = :e2 AND l.starts_on BETWEEN :from AND :to
                    WHERE t.deleted_at IS NULL AND t.days_per_year IS NOT NULL GROUP BY t.id ORDER BY t.name");
        $db->arrayBind([':e1' => $employeeId, ':y1' => $year, ':e2' => $employeeId, ':from' => "{$year}-01-01", ':to' => "{$year}-12-31"]);
        $quotas = [];
        foreach ($db->resultSet() ?: [] as $row) {
            $quotas[$row['id']] = ['name' => $row['name'], 'quota' => (string) $row['quota'], 'taken' => (string) $row['taken'], 'pending' => (string) $row['pending'],
                'left' => bcsub(bcsub((string) $row['quota'], (string) $row['taken'], 1), (string) $row['pending'], 1)];
        }

        return $quotas;
    }

    /** Leave that touches a range of days, or null. */
    public static function on(Connection $db, string $employeeId, string $from, string $to, array $statuses = ['approved']): ?array
    {
        return Model::on($db, 'erp_leaves')->where('employee_id', $employeeId)->whereIn(['status' => $statuses])->where('starts_on', $to, '<=')->where('ends_on', $from, '>=')->get(1) ?: null;
    }

    /** A query for leave with employee and type. */
    public static function query(): Model
    {
        return (new Model('erp_leaves'))->select('erp_leaves.*, erp_employees.name AS employee, erp_employees.number, erp_leave_types.name AS type')
            ->join('erp_employees', 'erp_employees.id = erp_leaves.employee_id', 'INNER')->join('erp_leave_types', 'erp_leave_types.id = erp_leaves.type_id', 'INNER');
    }

    /** "12" or "2.5" */
    public static function number(string $days): string
    {
        return str_contains($days, '.') ? rtrim(rtrim($days, '0'), '.') : $days;
    }

    /** @return list<string> The dates of a leave that count */
    private static function workDays(Connection $db, array $employee, array $leave): array
    {
        return WorkDays::between($leave['starts_on'], $leave['ends_on'], $employee['work_days'], WorkDays::holidays($db, $leave['starts_on'], $leave['ends_on']));
    }

    /** Nobody is at work and on leave on the same working day, unless it is half a day. */
    private static function assertNotPresent(Connection $db, array $employee, array $leave): void
    {
        $dates = $leave['is_half'] ? [] : self::workDays($db, $employee, $leave);
        if ($dates === []) {
            return;
        }
        $present = Model::on($db, 'erp_attendance')->select('work_date')->where('employee_id', $employee['id'])->where('status', 'present')
            ->whereIn(['work_date' => $dates])->orderBy('work_date', 'ASC')->get(1);
        if ($present) {
            throw new \DomainException("Attendance says present on {$present['work_date']}. Correct that first.");
        }
    }
}
