<?php

declare(strict_types=1);

namespace App\Modules\ErpHr;

use App\Modules\ErpCore\Period;
use Core\Database\Connection;
use Core\Model;

/** Who was at work, one record per employee and day. */
final class Attendance
{
    public const STATUSES = ['present' => 'Present', 'absent' => 'Absent'];

    /** Someone who clocked in this many hours ago or less is still at work, also after midnight */
    private const LONGEST_SHIFT = 16;

    /**
     * Enter or correct one day.
     *
     * @param array{status: string, clock_in: string, clock_out: string, break_minutes: int, note: string} $data Times as HH:MM or ''
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, string $employeeId, string $date, array $data): void
    {
        $employee = Employees::lock($db, $employeeId);
        Employees::assertUnpaid($employee, 'closed_until', $date);
        self::assertPossible($db, $employee, $date);
        self::write($db, $employeeId, $date, self::record($date, $data));
    }

    public static function clear(Connection $db, string $employeeId, string $date): void
    {
        Employees::assertUnpaid(Employees::lock($db, $employeeId), 'closed_until', $date);
        Model::on($db, 'erp_attendance')->where('employee_id', $employeeId)->where('work_date', $date)->delete();
    }

    /**
     * Enter the same for everybody who should work on a day and has no record or leave yet.
     *
     * @return int For how many
     */
    public static function fill(Connection $db, string $date, string $department, array $data): int
    {
        $record = self::record($date, $data);
        if ($date > date('Y-m-d')) {
            throw new \DomainException('This day has not come yet.');
        }
        $holidays = WorkDays::holidays($db, $date, $date);
        $usual    = WorkDays::usual();
        $count    = 0;
        foreach (Employees::during($db, $date, $date, $department) as $employee) {
            if (WorkDays::between($date, $date, $employee['work_days'] ?: $usual, $holidays) === []) {
                continue;
            }
            $closed = Employees::lock($db, $employee['id'])['closed_until'];
            if (($closed === null || $date > $closed) && !self::of($db, $employee['id'], $date) && !Leaves::on($db, $employee['id'], $date, $date)) {
                self::write($db, $employee['id'], $date, $record);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Clock in, or out when already at work.
     *
     * @return string 'in' or 'out'
     * @throws \DomainException The message is meant for the user
     */
    public static function clock(Connection $db, string $employeeId): string
    {
        $employee = Employees::lock($db, $employeeId);
        $now      = new \DateTimeImmutable(date('Y-m-d H:i:00'));
        $open     = self::open($db, $employeeId);
        if ($open) {
            Employees::assertUnpaid($employee, 'closed_until', $open['work_date']);
            if ($now <= new \DateTimeImmutable($open['clock_in'])) {
                throw new \DomainException('You have only just clocked in.');
            }
            Model::on($db, 'erp_attendance')->where('id', $open['id'])->update([
                'clock_out' => $now->format('Y-m-d H:i:s'), 'minutes' => self::minutes(new \DateTimeImmutable($open['clock_in']), $now, (int) $open['break_minutes']),
            ]);
            return 'out';
        }

        $today = $now->format('Y-m-d');
        if (self::of($db, $employeeId, $today)) {
            throw new \DomainException('Your day is already recorded. Ask HR if it has to be corrected.');
        }
        self::assertPossible($db, $employee, $today);
        Model::on($db, 'erp_attendance')->save(['employee_id' => $employeeId, 'work_date' => $today, 'status' => 'present', 'clock_in' => $now->format('Y-m-d H:i:s'), 'source' => 'self']);

        return 'in';
    }

    /** The record of somebody who clocked in and not out yet, or null. */
    public static function open(Connection $db, string $employeeId): ?array
    {
        return Model::on($db, 'erp_attendance')->where('employee_id', $employeeId)->where('source', 'self')->whereNotNull('clock_in')->whereNull('clock_out')
            ->where('clock_in', date('Y-m-d H:i:s', time() - self::LONGEST_SHIFT * 3600), '>=')->orderBy('clock_in', 'DESC')->get(1) ?: null;
    }

    /**
     * Add up a range of days for everybody who worked here then.
     *
     * "missing" counts working days up to today with neither attendance nor leave.
     *
     * @return list<array{id: string, number: string, name: string, work_days: int, present: float, absent: float, paid_leave: float, unpaid_leave: float, missing: float, minutes: int}>
     */
    public static function summary(Connection $db, string $from, string $to, string $department = '', ?string $employeeId = null): array
    {
        $records = $leaves = [];
        $query   = Model::on($db, 'erp_attendance')->select('employee_id, work_date, status, minutes')->where('work_date', $from, '>=')->where('work_date', $to, '<=');
        foreach (($employeeId === null ? $query : $query->where('employee_id', $employeeId))->get() ?: [] as $row) {
            $records[$row['employee_id']][$row['work_date']] = $row;
        }
        $query = Model::on($db, 'erp_leaves')->select('erp_leaves.employee_id, erp_leaves.starts_on, erp_leaves.ends_on, erp_leaves.is_half, erp_leave_types.is_paid')
            ->join('erp_leave_types', 'erp_leave_types.id = erp_leaves.type_id', 'INNER')
            ->where('erp_leaves.status', 'approved')->where('erp_leaves.starts_on', $to, '<=')->where('erp_leaves.ends_on', $from, '>=');
        foreach (($employeeId === null ? $query : $query->where('erp_leaves.employee_id', $employeeId))->get() ?: [] as $row) {
            $leaves[$row['employee_id']][] = $row;
        }
        $holidays = WorkDays::holidays($db, $from, $to);
        $usual    = WorkDays::usual();
        $today    = date('Y-m-d');

        $summary = [];
        foreach (Employees::during($db, $from, $to, $department) as $employee) {
            if ($employeeId !== null && $employee['id'] !== $employeeId) {
                continue;
            }
            $sum  = ['id' => $employee['id'], 'number' => $employee['number'], 'name' => $employee['name'], 'work_days' => 0, 'present' => 0.0, 'absent' => 0.0, 'paid_leave' => 0.0, 'unpaid_leave' => 0.0, 'missing' => 0.0, 'minutes' => 0];
            $own  = $records[$employee['id']] ?? [];
            $work = WorkDays::between(max($from, $employee['joined_on']), min($to, $employee['left_on'] ?? $to), $employee['work_days'] ?: $usual, $holidays);
            foreach (array_unique([...$work, ...array_keys($own)]) as $date) {
                $isWork = in_array($date, $work, true);
                $record = $own[$date] ?? null;
                $leave  = 0.0;
                foreach ($isWork ? $leaves[$employee['id']] ?? [] : [] as $row) {
                    if ($row['starts_on'] <= $date && $row['ends_on'] >= $date) {
                        $leave = $row['is_half'] ? 0.5 : 1.0;
                        $sum[$row['is_paid'] ? 'paid_leave' : 'unpaid_leave'] += $leave;
                    }
                }
                $sum['work_days'] += $isWork ? 1 : 0;
                $sum['minutes']   += (int) ($record['minutes'] ?? 0);
                if (($record['status'] ?? '') === 'present') {
                    $sum['present'] += 1 - $leave;
                } elseif ($leave < 1 && $record !== null) {
                    $sum['absent'] += 1 - $leave;
                } elseif ($leave < 1 && $date <= $today) {
                    $sum['missing'] += 1 - $leave;
                }
            }
            $summary[] = $sum;
        }

        return $summary;
    }

    /** "7:30" */
    public static function hours(?int $minutes): string
    {
        return $minutes === null ? '' : sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private static function of(Connection $db, string $employeeId, string $date): ?array
    {
        return Model::on($db, 'erp_attendance')->where('employee_id', $employeeId)->where('work_date', $date)->get(1) ?: null;
    }

    private static function assertPossible(Connection $db, array $employee, string $date): void
    {
        Period::checkDate($date);
        if ($date > date('Y-m-d')) {
            throw new \DomainException('This day has not come yet.');
        }
        Employees::assertEmployed($employee, $date, $date);
        $leave = Leaves::on($db, $employee['id'], $date, $date);
        if ($leave && !$leave['is_half'] && WorkDays::between($date, $date, $employee['work_days'], WorkDays::holidays($db, $date, $date)) !== []) {
            throw new \DomainException("\"{$employee['name']}\" is on leave that day. Cancel the leave first.");
        }
    }

    /** The columns to save for what was typed. */
    private static function record(string $date, array $data): array
    {
        Period::checkDate($date);
        if (!isset(self::STATUSES[$data['status']])) {
            throw new \DomainException('Choose present or absent.');
        }
        $record = ['status' => $data['status'], 'clock_in' => null, 'clock_out' => null, 'break_minutes' => 0, 'minutes' => null, 'note' => $data['note'], 'source' => 'manual'];
        if ($data['status'] === 'absent') {
            return $record;
        }
        foreach (['clock_in', 'clock_out'] as $column) {
            if ($data[$column] !== '' && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $data[$column]) !== 1) {
                throw new \DomainException("\"{$data[$column]}\" is not a time, such as 08:30.");
            }
        }
        if ($data['clock_in'] === '') {
            if ($data['clock_out'] !== '' || $data['break_minutes'] !== 0) {
                throw new \DomainException('Enter when the work started.');
            }
            return $record;
        }
        if ($data['break_minutes'] < 0) {
            throw new \DomainException('The break cannot be negative.');
        }
        $in                      = new \DateTimeImmutable("{$date} {$data['clock_in']}");
        $record['clock_in']      = $in->format('Y-m-d H:i:s');
        $record['break_minutes'] = $data['break_minutes'];
        if ($data['clock_out'] !== '') {
            $out = new \DateTimeImmutable("{$date} {$data['clock_out']}");
            $out = $out <= $in ? $out->modify('+1 day') : $out; // a night shift
            if ($data['break_minutes'] * 60 >= $out->getTimestamp() - $in->getTimestamp()) {
                throw new \DomainException('The break is as long as the work.');
            }
            $record['clock_out'] = $out->format('Y-m-d H:i:s');
            $record['minutes']   = self::minutes($in, $out, $data['break_minutes']);
        }

        return $record;
    }

    private static function minutes(\DateTimeImmutable $in, \DateTimeImmutable $out, int $break): int
    {
        return max(0, intdiv($out->getTimestamp() - $in->getTimestamp(), 60) - $break);
    }

    private static function write(Connection $db, string $employeeId, string $date, array $record): void
    {
        $existing = self::of($db, $employeeId, $date);
        if ($existing) {
            Model::on($db, 'erp_attendance')->where('id', $existing['id'])->update($record);
        } else {
            Model::on($db, 'erp_attendance')->save($record + ['employee_id' => $employeeId, 'work_date' => $date]);
        }
    }
}
