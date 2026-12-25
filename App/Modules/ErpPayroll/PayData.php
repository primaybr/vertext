<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll;

use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpHr\Employees;
use Core\Database\Connection;
use Core\Model;

/** What payroll knows about an employee beyond the contract: tax status, components, social security. */
final class PayData
{
    /**
     * Tax status from a year on. What was earned before applies to that year only.
     *
     * @param array{status: string, treatment: string, annualise: int, prior_net: string, prior_tax: string} $data
     * @throws \DomainException The message is meant for the user
     */
    public static function saveTax(Connection $db, string $employeeId, int $year, array $data): void
    {
        Employees::lock($db, $employeeId);
        if ($year < 2000 || $year > 2100) {
            throw new \DomainException('Enter a year between 2000 and 2100.');
        }
        $table = PaySetup::taxTableOn($db, "{$year}-12-31");
        if ($data['status'] !== '' && !isset($table['statuses'][$data['status']])) {
            throw new \DomainException('Choose the tax status from the list.');
        }
        if ($data['treatment'] !== '' && !isset(WageTax::TREATMENTS[$data['treatment']])) {
            throw new \DomainException('Choose how the income is taxed.');
        }
        if (Money::cmp($data['prior_net'], '0') < 0 || Money::cmp($data['prior_tax'], '0') < 0) {
            throw new \DomainException('Amounts from before cannot be negative.');
        }
        Model::on($db, 'erp_pay_tax_profiles')->where('employee_id', $employeeId)->where('year', $year)->delete();
        Model::on($db, 'erp_pay_tax_profiles')->save($data + ['employee_id' => $employeeId, 'year' => $year]);
    }

    /** @param list<string> $schemeIds The schemes the employee takes part in */
    public static function saveSchemes(Connection $db, string $employeeId, array $schemeIds): void
    {
        Employees::lock($db, $employeeId);
        foreach (Model::on($db, 'erp_pay_schemes')->select('id')->whereNull('deleted_at')->get() ?: [] as $scheme) {
            Model::on($db, 'erp_pay_exclusions')->where('employee_id', $employeeId)->where('scheme_id', $scheme['id'])->delete();
            if (!in_array($scheme['id'], $schemeIds, true)) {
                Model::on($db, 'erp_pay_exclusions')->save(['employee_id' => $employeeId, 'scheme_id' => $scheme['id']]);
            }
        }
    }

    /**
     * Give somebody a component, or change it. A new amount of the same one ends the old on the day before.
     *
     * @param array{component_id: string, amount: string, starts_on: string, ends_on: ?string} $data
     * @throws \DomainException The message is meant for the user
     */
    public static function saveComponent(Connection $db, string $employeeId, ?string $id, array $data): void
    {
        $employee  = Employees::lock($db, $employeeId);
        $component = Model::on($db, 'erp_pay_components')->where('id', $data['component_id'])->whereNull('deleted_at')->get(1);
        if (!$component || $component['basis'] === 'once') {
            throw new \DomainException('Choose a component.');
        }
        if (Money::cmp($data['amount'], '0') <= 0) {
            throw new \DomainException('The amount has to be more than zero.');
        }
        Period::checkDate($data['starts_on']);
        if ($data['ends_on'] !== null && Period::checkDate($data['ends_on'])->format('Y-m-d') < $data['starts_on']) {
            throw new \DomainException('It cannot end before it starts.');
        }
        Employees::assertEmployed($employee, $data['starts_on'], $data['starts_on']);
        foreach (Model::on($db, 'erp_pay_assignments')->where('employee_id', $employeeId)->where('component_id', $component['id'])->get() ?: [] as $other) {
            if ($other['id'] === $id || $other['starts_on'] > ($data['ends_on'] ?? '9999-12-31') || ($other['ends_on'] ?? '9999-12-31') < $data['starts_on']) {
                continue;
            }
            if ($id !== null || $other['starts_on'] >= $data['starts_on']) {
                throw new \DomainException("\"{$component['name']}\" is already paid from {$other['starts_on']}. Change that entry instead.");
            }
            Model::on($db, 'erp_pay_assignments')->where('id', $other['id'])->update(['ends_on' => (new \DateTimeImmutable($data['starts_on']))->modify('-1 day')->format('Y-m-d')]);
        }
        if ($id === null) {
            Model::on($db, 'erp_pay_assignments')->save($data + ['employee_id' => $employeeId]);
        } elseif (Model::on($db, 'erp_pay_assignments')->where('id', $id)->where('employee_id', $employeeId)->update($data) !== 1) {
            throw new \DomainException('This entry no longer exists.');
        }
    }

    public static function deleteComponent(Connection $db, string $employeeId, string $id): void
    {
        Employees::lock($db, $employeeId);
        Model::on($db, 'erp_pay_assignments')->where('id', $id)->where('employee_id', $employeeId)->delete();
    }
}
