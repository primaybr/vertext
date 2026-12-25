<?php

declare(strict_types=1);

namespace App\Modules\ErpHr;

use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use Core\Database\Connection;
use Core\Model;

/** Employment contracts. An employee has at most one on any day; a new salary is a new contract. */
final class Contracts
{
    public const TYPES = ['permanent' => 'Permanent', 'fixed' => 'Fixed term', 'probation' => 'Probation', 'intern' => 'Internship', 'casual' => 'Casual'];
    public const PER   = ['month' => 'per month', 'day' => 'per day', 'hour' => 'per hour'];

    /**
     * Add or change a contract. A new one ends the one before it.
     *
     * @param  array{type: string, starts_on: string, ends_on: ?string, note: string, salary?: ?string, salary_per?: string} $data Salary left out stays as it is
     * @return bool Whether an earlier contract was ended
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, string $employeeId, ?string $id, array $data): bool
    {
        $employee = Employees::lock($db, $employeeId);
        self::check($data);
        Employees::assertEmployed($employee, $data['starts_on'], $data['ends_on'] ?? $data['starts_on']);
        if ($employee['left_on'] !== null && $data['ends_on'] === null) {
            throw new \DomainException("\"{$employee['name']}\" left on {$employee['left_on']}, so the contract needs an end.");
        }

        $ended = false;
        foreach (Model::on($db, 'erp_contracts')->where('employee_id', $employeeId)->orderBy('starts_on', 'ASC')->get() ?: [] as $other) {
            $overlaps = $other['id'] !== $id && $other['starts_on'] <= ($data['ends_on'] ?? '9999-12-31') && ($other['ends_on'] ?? '9999-12-31') >= $data['starts_on'];
            if (!$overlaps) {
                continue;
            }
            if ($id !== null || $other['starts_on'] >= $data['starts_on']) {
                throw new \DomainException("This overlaps the contract that starts on {$other['starts_on']}.");
            }
            Model::on($db, 'erp_contracts')->where('id', $other['id'])->update(['ends_on' => (new \DateTimeImmutable($data['starts_on']))->modify('-1 day')->format('Y-m-d')]);
            $ended = true;
        }

        if ($id === null) {
            Model::on($db, 'erp_contracts')->save($data + ['employee_id' => $employeeId]);
        } elseif (Model::on($db, 'erp_contracts')->where('id', $id)->where('employee_id', $employeeId)->update($data) !== 1) {
            throw new \DomainException('This contract no longer exists.');
        }

        return $ended;
    }

    public static function delete(Connection $db, string $employeeId, string $id): void
    {
        Employees::lock($db, $employeeId);
        if (Model::on($db, 'erp_contracts')->where('id', $id)->where('employee_id', $employeeId)->delete() !== 1) {
            throw new \DomainException('This contract no longer exists.');
        }
    }

    private static function check(array $data): void
    {
        if (!isset(self::TYPES[$data['type']])) {
            throw new \DomainException('Choose the type of contract.');
        }
        Period::checkDate($data['starts_on']);
        if ($data['ends_on'] !== null) {
            Period::checkDate($data['ends_on']);
            if ($data['ends_on'] < $data['starts_on']) {
                throw new \DomainException('The contract cannot end before it starts.');
            }
        } elseif ($data['type'] === 'fixed') {
            throw new \DomainException('A fixed-term contract needs an end.');
        }
        if (isset($data['salary']) && Money::cmp($data['salary'], '0') < 0) {
            throw new \DomainException('The salary cannot be negative.');
        }
        if (isset($data['salary_per']) && !isset(self::PER[$data['salary_per']])) {
            throw new \DomainException('Choose whether the salary is per month, day or hour.');
        }
    }
}
