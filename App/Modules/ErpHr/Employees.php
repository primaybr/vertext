<?php

declare(strict_types=1);

namespace App\Modules\ErpHr;

use App\CMS\Vault;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/** The people who work here, and who used to. */
final class Employees
{
    public const SEQUENCE = 'employee';
    public const FILTERS  = ['' => 'Working here', 'ending' => 'Contract ends soon', 'left' => 'Left'];

    /** Columns that only people with erp.hr.private see, with their maximum length */
    public const PRIVATE = ['address' => 1000, 'emergency_contact' => 255, 'national_id' => 40, 'tax_number' => 40, 'bank_name' => 100, 'bank_holder' => 200, 'bank_account' => 60];

    /** Those of them that are encrypted */
    public const SEALED = ['national_id', 'tax_number', 'bank_account'];

    /** Days ahead for "contract ends soon" */
    public const SOON = 30;

    /**
     * @param  array{name: string, user_id: ?string, department_id: ?string, manager_id: ?string, job_title: string, email: string, phone: string, work_days: string, joined_on: string, notes: string} $data
     * @return string The employee's id
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, ?string $id, array $data): string
    {
        Tx::require($db);
        $before = $id === null ? null : self::lock($db, $id);
        if ($data['name'] === '') {
            throw new \DomainException('The name is required.');
        }
        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException("\"{$data['email']}\" is not a valid email address.");
        }
        Period::checkDate($data['joined_on']);
        if ($before !== null) {
            if ($before['paid_until'] !== null && $data['joined_on'] !== $before['joined_on']) {
                throw new \DomainException("\"{$before['name']}\" has already been paid, so the first day cannot change.");
            }
            self::checkJoined($db, $before, $data['joined_on']);
        }
        if ($data['department_id'] !== null && !Model::on($db, 'erp_departments')->select('id')->where('id', $data['department_id'])->whereNull('deleted_at')->get(1)
            && $data['department_id'] !== ($before['department_id'] ?? null)) {
            throw new \DomainException('This department no longer exists.');
        }
        if ($data['user_id'] !== null) {
            self::checkUser($db, $id, $data['user_id']);
        }
        if ($data['manager_id'] !== null) {
            self::checkManager($db, $id, $data['manager_id']);
        }

        if ($id === null) {
            return (string) Model::on($db, 'erp_employees')->save($data + ['number' => Sequence::next($db, self::SEQUENCE, $data['joined_on'])]);
        }
        Model::on($db, 'erp_employees')->where('id', $id)->update($data);

        return $id;
    }

    /** The employee, locked until the transaction ends. @throws \DomainException When it does not exist or is in the trash */
    public static function lock(Connection $db, string $id): array
    {
        Tx::require($db);
        $db->query('SELECT * FROM erp_employees WHERE id = :id AND deleted_at IS NULL FOR UPDATE');
        $db->arrayBind([':id' => $id]);

        return $db->single() ?: throw new \DomainException('This employee no longer exists.');
    }

    /**
     * What erp.hr.private protects, readable. Null stands for a value that this site's key cannot open.
     *
     * @return array<string, ?string>
     */
    public static function openPrivate(array $employee): array
    {
        $private = ['birth_date' => (string) $employee['birth_date']] + array_intersect_key($employee, self::PRIVATE);
        foreach (self::SEALED as $column) {
            $private[$column] = $employee[$column] === '' ? '' : Vault::open($employee[$column], "employee.{$column}");
        }

        return $private;
    }

    /**
     * @param array<string, string> $data The columns of PRIVATE and birth_date
     * @throws \DomainException The message is meant for the user
     */
    public static function savePrivate(Connection $db, string $id, array $data): void
    {
        $before = self::openPrivate(self::lock($db, $id));
        if ($data['birth_date'] !== '' && Period::checkDate($data['birth_date'])->format('Y-m-d') >= date('Y-m-d')) {
            throw new \DomainException('The birth date has to be in the past.');
        }
        $country = (string) Company::current()['country'];
        if ($country === 'ID' && $data['national_id'] !== '' && preg_match('/^\d{16}$/D', $data['national_id']) !== 1) {
            throw new \DomainException('An NIK has 16 digits.');
        }
        Company::checkTaxNumber($country, $data['tax_number']);
        foreach (self::SEALED as $column) {
            if ($data[$column] === '' && $before[$column] === null) {
                unset($data[$column]); // it could not be shown, so an empty field does not mean "remove it"
            } elseif ($data[$column] !== '') {
                $data[$column] = Vault::seal($data[$column], "employee.{$column}");
            }
        }
        Model::on($db, 'erp_employees')->where('id', $id)->update(['birth_date' => $data['birth_date'] ?: null] + $data);
    }

    /** Record the last working day. The contract that runs then ends with it. */
    public static function leave(Connection $db, string $id, string $lastDay, string $reason): void
    {
        $employee = self::lock($db, $id);
        Period::checkDate($lastDay);
        if ($lastDay < $employee['joined_on']) {
            throw new \DomainException('The last day cannot be before the first.');
        }
        self::assertUnpaid($employee, 'paid_until', (new \DateTimeImmutable($lastDay))->modify('+1 day')->format('Y-m-d'));
        foreach ([
            ['erp_contracts', 'starts_on', 'There is a contract that starts later. Delete it first.', false],
            ['erp_attendance', 'work_date', 'There is attendance after this day. Correct it first.', false],
            ['erp_leaves', 'ends_on', 'There is leave after this day. Cancel it first.', true],
        ] as [$table, $column, $message, $isLeave]) {
            $later = Model::on($db, $table)->select('id')->where('employee_id', $id)->where($column, $lastDay, '>');
            if ($isLeave) {
                $later->whereIn(['status' => ['pending', 'approved']]);
            }
            if ($later->get(1)) {
                throw new \DomainException($message);
            }
        }
        Model::on($db, 'erp_contracts')->where('employee_id', $id)->whereRaw('(ends_on IS NULL OR ends_on > :last)', [':last' => $lastDay])->update(['ends_on' => $lastDay]);
        Model::on($db, 'erp_employees')->where('id', $id)->update(['left_on' => $lastDay, 'leaving_reason' => $reason]);
    }

    /** Undo leave(). The contract keeps its end. */
    public static function stay(Connection $db, string $id): void
    {
        $employee = self::lock($db, $id);
        if ($employee['left_on'] === null) {
            throw new \DomainException('This employee has not left.');
        }
        if ($employee['paid_until'] !== null && $employee['left_on'] <= $employee['paid_until']) {
            throw new \DomainException("The last payroll of \"{$employee['name']}\" is done. Reverse it first, or add a new employee.");
        }
        Model::on($db, 'erp_employees')->where('id', $id)->update(['left_on' => null, 'leaving_reason' => '']);
    }

    /** Only for somebody entered by mistake: whoever has records gets a last day instead. */
    public static function delete(Connection $db, string $id, ?string $userId): string
    {
        $employee = self::lock($db, $id);
        foreach (['erp_contracts', 'erp_attendance', 'erp_leaves'] as $table) {
            if (Model::on($db, $table)->select('id')->where('employee_id', $id)->get(1)) {
                throw new \DomainException("\"{$employee['name']}\" has contracts, attendance or leave, which have to be kept. Enter a last day instead.");
            }
        }
        // Without the account, which somebody else may get in the meantime
        Model::on($db, 'erp_employees')->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => $userId, 'user_id' => null]);

        return $employee['name'];
    }

    /** The employee who belongs to a user account and works here today, or null. */
    public static function ofUser(?string $userId): ?array
    {
        return $userId === null ? null : (self::query()->where('erp_employees.user_id', $userId)->get(1) ?: null);
    }

    /** A query for employees with the name of their department. */
    public static function query(string $filter = '', string $search = '', string $department = ''): Model
    {
        $today = date('Y-m-d');
        $query = (new Model('erp_employees'))->select('erp_employees.*, erp_departments.name AS department')
            ->join('erp_departments', 'erp_departments.id = erp_employees.department_id', 'LEFT')->whereNull('erp_employees.deleted_at');
        if ($filter === 'left') {
            $query->where('erp_employees.left_on', $today, '<');
        } else {
            $query->whereRaw('(erp_employees.left_on IS NULL OR erp_employees.left_on >= :today)', [':today' => $today]);
        }
        if ($filter === 'ending') {
            $query->whereRaw('erp_employees.left_on IS NULL AND (SELECT MAX(COALESCE(c.ends_on, \'9999-12-31\')) FROM erp_contracts c WHERE c.employee_id = erp_employees.id) <= :soon', [':soon' => date('Y-m-d', strtotime('+' . self::SOON . ' days'))]);
        }
        if ($search !== '') {
            $query->whereRaw("CONCAT_WS(' ', erp_employees.number, erp_employees.name, erp_employees.job_title, erp_employees.email, erp_employees.phone, erp_departments.name) ILIKE :search", [':search' => '%' . addcslashes($search, '%_\\') . '%']);
        }
        if ($department !== '') {
            $query->where('erp_employees.department_id', $department);
        }

        return $query;
    }

    /** Everybody who worked here at some time between two dates. @return list<array> */
    public static function during(Connection $db, string $from, string $to, string $department = ''): array
    {
        $query = Model::on($db, 'erp_employees')->select('id, number, name, job_title, work_days, joined_on, left_on, department_id, closed_until')->whereNull('deleted_at')
            ->where('joined_on', $to, '<=')->whereRaw('(left_on IS NULL OR left_on >= :from)', [':from' => $from]);
        if ($department !== '') {
            $query->where('department_id', $department);
        }

        return $query->orderBy('name', 'ASC')->get() ?: [];
    }

    /** @throws \DomainException When the employee does not work here on that day */
    public static function assertEmployed(array $employee, string $from, string $to): void
    {
        if ($from < $employee['joined_on']) {
            throw new \DomainException("\"{$employee['name']}\" started on {$employee['joined_on']}.");
        }
        if ($employee['left_on'] !== null && $to > $employee['left_on']) {
            throw new \DomainException("\"{$employee['name']}\" left on {$employee['left_on']}.");
        }
    }

    /**
     * Record that somebody was paid. From then on what the payment was based on cannot change:
     * contracts up to $paidUntil, attendance and leave up to $closedUntil. Null opens everything again.
     */
    public static function close(Connection $db, string $id, ?string $paidUntil, ?string $closedUntil): void
    {
        Tx::require($db);
        Model::on($db, 'erp_employees')->where('id', $id)->update(['paid_until' => $paidUntil, 'closed_until' => $closedUntil]);
    }

    /**
     * @param  string $column paid_until for contracts, closed_until for attendance and leave
     * @throws \DomainException When the day is part of a payroll
     */
    public static function assertUnpaid(array $employee, string $column, string $date): void
    {
        if ($employee[$column] !== null && $date <= $employee[$column]) {
            throw new \DomainException("\"{$employee['name']}\" is already paid for the time up to {$employee[$column]}. Correct the difference in the next payroll, or reverse the last one first.");
        }
    }

    private static function checkJoined(Connection $db, array $employee, string $joinedOn): void
    {
        if ($employee['left_on'] !== null && $joinedOn > $employee['left_on']) {
            throw new \DomainException('The first day cannot be after the last.');
        }
        $db->query('SELECT LEAST((SELECT MIN(starts_on) FROM erp_contracts WHERE employee_id = :a), (SELECT MIN(work_date) FROM erp_attendance WHERE employee_id = :b),
                    (SELECT MIN(starts_on) FROM erp_leaves WHERE employee_id = :c AND status IN (\'pending\', \'approved\'))) AS earliest');
        $db->arrayBind([':a' => $employee['id'], ':b' => $employee['id'], ':c' => $employee['id']]);
        $earliest = $db->single()['earliest'];
        if ($earliest !== null && $joinedOn > $earliest) {
            throw new \DomainException("There are contracts, attendance or leave from {$earliest} on, so the first day cannot be later.");
        }
    }

    private static function checkUser(Connection $db, ?string $id, string $userId): void
    {
        if (!Model::on($db, 'users')->select('id')->where('id', $userId)->whereNull('deleted_at')->get(1)) {
            throw new \DomainException('This user account no longer exists.');
        }
        $other = Model::on($db, 'erp_employees')->select('id, name')->where('user_id', $userId)->whereNull('deleted_at')->get(1);
        if ($other && $other['id'] !== $id) {
            throw new \DomainException("This user account already belongs to \"{$other['name']}\".");
        }
    }

    /** Nobody reports to themselves, not even through others. */
    private static function checkManager(Connection $db, ?string $id, string $managerId): void
    {
        $db->query('SELECT pg_advisory_xact_lock(hashtext(\'erp_employees.manager\'))'); // two changes at once could close a circle
        $db->execute();
        $db->query('WITH RECURSIVE chain AS (
                        SELECT id, manager_id FROM erp_employees WHERE id = :manager AND deleted_at IS NULL
                        UNION SELECT e.id, e.manager_id FROM erp_employees e JOIN chain ON chain.manager_id = e.id
                    ) SELECT id FROM chain');
        $db->arrayBind([':manager' => $managerId]);
        $chain = array_column($db->resultSet() ?: [], 'id');
        if ($chain === []) {
            throw new \DomainException('This manager no longer exists.');
        }
        if ($id !== null && in_array($id, $chain, true)) {
            throw new \DomainException('This would make the employee their own manager.');
        }
    }
}
