<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll;

use App\Modules\ErpCore\Money;
use App\Modules\ErpHr\Attendance;
use App\Modules\ErpHr\Employees;
use App\Modules\ErpHr\WorkDays;
use Core\Database\Connection;
use Core\Model;

/**
 * Works out what everybody gets in a payroll. It only reads: Runs saves the result,
 * and builds it again before booking to see whether anything has changed.
 */
final class Payslips
{
    private array $slips  = [];
    private array $issues = [];

    /** First and last day of the month */
    private string $from;
    private string $to;

    private array $contracts;
    private array $assignments;
    private array $extras;
    private array $exclusions;
    private array $profiles;
    private array $schemes;
    private array $earlier;
    private array $summaries = [];
    private ?array $taxTable;
    private string $usualDays;

    private int $missing = 0;

    private function __construct(private Connection $db, private array $run)
    {
        $this->from = $run['period'];
        $this->to   = (new \DateTimeImmutable($run['period']))->format('Y-m-t');
    }

    /**
     * @param  array $run A row of erp_pay_runs
     * @return array{slips: list<array>, issues: list<array{employee_id: ?string, name: string, text: string, stop: bool}>} "stop" when it cannot be paid like this
     */
    public static function build(Connection $db, array $run): array
    {
        $build = new self($db, $run);
        $build->load();
        $regular = $run['kind'] === 'regular';
        foreach (Employees::during($db, $regular ? min($build->from, $run['days_from']) : $build->from, $build->to) as $employee) {
            if ($regular || isset($build->extras[$employee['id']])) {
                $build->add($employee);
            }
            unset($build->extras[$employee['id']]);
        }
        foreach ($build->extras as $rows) {
            $build->issue($rows[0]['employee_id'], $rows[0]['employee'], 'Does not work here in this time, so the entries cannot be paid. Remove them.', true);
        }
        if ($build->missing > 0) {
            $build->issue(null, '', "{$build->missing} working days have neither attendance nor leave. Monthly salaries are paid for them as if worked.");
        }
        if ($build->taxTable === null) {
            $build->issue(null, '', 'No tax table applies to this month, so no income tax is withheld.');
        }

        return ['slips' => $build->slips, 'issues' => $build->issues];
    }

    private function load(): void
    {
        $db    = $this->db;
        $group = static function (array $rows): array {
            $by = [];
            foreach ($rows as $row) {
                $by[$row['employee_id']][] = $row;
            }

            return $by;
        };
        $year  = (int) substr($this->from, 0, 4);
        $first = $this->run['kind'] === 'regular' ? min($this->from, $this->run['days_from']) : $this->from;

        $this->usualDays = WorkDays::usual();
        $this->schemes   = PaySetup::schemesOn($db, $this->from);
        $this->taxTable  = PaySetup::taxTableOn($db, $this->from);
        $this->contracts = $group(Model::on($db, 'erp_contracts')->where('starts_on', $this->to, '<=')->whereRaw('(ends_on IS NULL OR ends_on >= :first)', [':first' => $first])->orderBy('starts_on', 'ASC')->get() ?: []);
        $this->assignments = $group(Model::on($db, 'erp_pay_assignments')->select('erp_pay_assignments.*, c.name, c.kind, c.basis, c.affects_tax, c.in_wage, c.account_id')
            ->join('erp_pay_components c', 'c.id = erp_pay_assignments.component_id', 'INNER')->where('erp_pay_assignments.starts_on', $this->to, '<=')
            ->whereRaw('(erp_pay_assignments.ends_on IS NULL OR erp_pay_assignments.ends_on >= :first)', [':first' => $first])->orderBy('c.kind', 'DESC')->orderBy('c.name', 'ASC')->orderBy('erp_pay_assignments.starts_on', 'ASC')->get() ?: []);
        $this->extras = $group(Model::on($db, 'erp_pay_extras')->select('erp_pay_extras.*, c.name, c.kind, c.affects_tax, c.account_id, e.name AS employee')
            ->join('erp_pay_components c', 'c.id = erp_pay_extras.component_id', 'INNER')->join('erp_employees e', 'e.id = erp_pay_extras.employee_id', 'INNER')
            ->where('erp_pay_extras.run_id', $this->run['id'])->orderBy('c.kind', 'DESC')->orderBy('c.name', 'ASC')->orderBy('erp_pay_extras.id', 'ASC')->get() ?: []);
        $this->exclusions = array_map(static fn(array $rows): array => array_column($rows, 'scheme_id', 'scheme_id'), $group(Model::on($db, 'erp_pay_exclusions')->get() ?: []));
        $this->profiles   = array_map(static fn(array $rows): array => end($rows), $group(Model::on($db, 'erp_pay_tax_profiles')->where('year', $year, '<=')->orderBy('year', 'ASC')->get() ?: []));
        $this->earlier    = $group(Model::on($db, 'erp_pay_slips')->select('erp_pay_slips.employee_id, erp_pay_slips.treatment, erp_pay_slips.taxable, erp_pay_slips.contributions, erp_pay_slips.tax, r.period, r.kind')
            ->join('erp_pay_runs r', 'r.id = erp_pay_slips.run_id', 'INNER')->where('r.status', 'posted')->where('r.period', "{$year}-01-01", '>=')->where('r.period', $this->from, '<=')->get() ?: []);
        if ($this->run['kind'] === 'regular') {
            $this->summaries[$this->run['days_from'] . $this->run['days_to']] = array_column(Attendance::summary($db, $this->run['days_from'], $this->run['days_to']), null, 'id');
        }
    }

    private function add(array $employee): void
    {
        $id        = $employee['id'];
        $contracts = $this->contracts[$id] ?? [];
        $extras    = $this->extras[$id] ?? [];
        if ($contracts === []) {
            $this->issue($id, $employee['name'], 'Has no contract in this time and is not paid.', $extras !== []);
            return;
        }
        if ($this->run['kind'] === 'regular' && array_filter($contracts, static fn(array $c): bool => $c['salary'] === null) !== []) {
            $this->issue($id, $employee['name'], 'The contract has no salary.', true);
            return;
        }

        $lines = $days = [];
        $wage  = '0';
        if ($this->run['kind'] === 'regular') {
            [$lines, $days, $wage] = $this->regular($employee, $contracts);
        }
        foreach ($extras as $row) {
            $lines[] = self::line($row['kind'], $row['name'], $row['note'], $row['amount'], $row['account_id']) + ['affects_tax' => $row['affects_tax']];
        }
        foreach (Money::isZero($wage) ? [] : array_diff_key($this->schemes, $this->exclusions[$id] ?? []) as $scheme) {
            $base = $scheme['wage_min'] !== null && Money::cmp($wage, $scheme['wage_min']) < 0 ? $scheme['wage_min'] : $wage;
            $base = $scheme['wage_max'] !== null && Money::cmp($base, $scheme['wage_max']) > 0 ? $scheme['wage_max'] : $base;
            $lines[] = ['employer_amount' => Money::toCurrency(WageTax::percent($base, $scheme['employer_rate'])), 'is_taxable' => $scheme['is_taxable'], 'affects_tax' => $scheme['is_deductible']]
                + self::line('social', $scheme['name'], Money::plain($scheme['employee_rate']) . '% of ' . Money::format($base), WageTax::percent($base, $scheme['employee_rate']));
        }
        $lines = array_values(array_filter($lines, static fn(array $line): bool => !Money::isZero($line['amount']) || !Money::isZero($line['employer_amount'])));
        if ($lines === []) {
            return;
        }

        $sum = static fn(string $kind, string $column = 'amount', ?string $flag = null): string
            => Money::add(...array_column(array_filter($lines, static fn(array $line): bool => $line['kind'] === $kind && ($flag === null || !empty($line[$flag]))), $column));
        $slip = [
            'employee_id' => $id, 'employee_number' => $employee['number'], 'employee_name' => $employee['name'], 'job_title' => $employee['job_title'], 'department_id' => $employee['department_id'], 'days' => $days,
            'gross' => $sum('earning'), 'taxable' => Money::add($sum('earning', 'amount', 'affects_tax'), $sum('social', 'employer_amount', 'is_taxable')),
            'contributions' => Money::add($sum('social', 'amount', 'affects_tax'), $sum('deduction', 'amount', 'affects_tax')),
            'social_employee' => $sum('social'), 'social_employer' => $sum('social', 'employer_amount'), 'deductions' => $sum('deduction'),
        ];
        $slip += $this->tax($employee, end($contracts), $slip);
        if (!Money::isZero($slip['tax'])) {
            $lines[] = self::line('tax', 'Income tax', $slip['tax_steps']['method'] === 'yearly' ? 'Settled for the year' : '', $slip['tax']);
        }
        $slip['net'] = Money::sub(Money::sub(Money::sub($slip['gross'], $slip['tax']), $slip['social_employee']), $slip['deductions']);
        if (Money::cmp($slip['net'], '0') < 0) {
            $this->issue($id, $employee['name'], 'The deductions are higher than the pay by ' . Money::withSymbol(ltrim($slip['net'], '-')) . '.', true);
        }
        $slip['lines'] = array_map(static fn(array $line): array => array_diff_key($line, ['is_taxable' => 1, 'affects_tax' => 1]), $lines);
        $this->slips[] = $slip;
    }

    /**
     * Salary and components of a regular payroll.
     *
     * The salary is for the calendar month; days are counted from days_from to days_to.
     *
     * @return array{0: list<array>, 1: array<string, int|float>, 2: string} Lines, days, and the wage for social security
     */
    private function regular(array $employee, array $contracts): array
    {
        // Holidays count as paid days, so they stay in
        $month   = WorkDays::between($this->from, $this->to, $employee['work_days'] ?: $this->usualDays, []);
        $count   = static fn(array $range): int => count(array_filter($month, static fn(string $day): bool => $day >= $range['starts_on'] && $day <= ($range['ends_on'] ?? '9999-12-31')));
        $total   = (string) max(1, count($month));
        $lines   = [];
        $wage    = $earned = $cut = $basic = '0';
        $covered = $unpaid = 0;
        foreach ($contracts as $contract) {
            $worked = $this->summary($employee['id'], $contract);
            if ($contract['salary_per'] === 'month') {
                $part = $count($contract);
                if ($part > 0) {
                    $amount   = Money::toCurrency(Money::div(Money::mul($contract['salary'], (string) $part), $total));
                    $lines[]  = self::line('earning', 'Basic salary', $part === count($month) ? '' : "{$part} of {$total} working days", $amount) + ['affects_tax' => true];
                    $basic    = Money::add($basic, $amount);
                    $wage     = $contract['salary'];
                    $covered += $part;
                }
                $days     = $worked['absent'] + $worked['unpaid_leave'];
                $unpaid  += $days;
                $cut      = Money::add($cut, Money::div(Money::mul($contract['salary'], (string) $days), $total));
                $this->missing += (int) $worked['missing'];
                continue;
            }
            [$units, $note] = $contract['salary_per'] === 'day'
                ? [(string) ($worked['present'] + $worked['paid_leave']), self::days($worked['present'] + $worked['paid_leave'])]
                : [Money::div((string) $worked['minutes'], '60'), Attendance::hours($worked['minutes']) . ' hours'];
            $amount  = Money::toCurrency(Money::mul($contract['salary'], $units));
            $lines[] = self::line('earning', 'Wages', "{$note} at " . Money::format($contract['salary']), $amount) + ['affects_tax' => true];
            $earned  = Money::add($earned, $amount);
            $covered += $count($contract);
        }
        if (Money::cmp($cut, $basic) > 0) {
            $this->issue($employee['id'], $employee['name'], Money::plain((string) $unpaid) . ' unpaid days are more than the salary of this month covers. The rest is not deducted.');
            $cut = $basic;
        }
        if (!Money::isZero($cut)) {
            $lines[] = self::line('earning', 'Unpaid days', self::days($unpaid), Money::sub('0', $cut)) + ['affects_tax' => true];
        }

        $left = $covered === 0 ? '0' : Money::div((string) max(0, $covered - $unpaid), (string) $covered, 8);
        foreach ($this->assignments[$employee['id']] ?? [] as $row) {
            $active = array_values(array_filter($contracts, fn(array $c): bool => max($c['starts_on'], $row['starts_on'], $this->from) <= min($c['ends_on'] ?? $this->to, $row['ends_on'] ?? $this->to, $this->to)));
            $part   = array_sum(array_map(static fn(array $c): int => $count(['starts_on' => max($c['starts_on'], $row['starts_on']), 'ends_on' => min($c['ends_on'] ?? '9999-12-31', $row['ends_on'] ?? '9999-12-31')]), $active));
            $days   = $row['basis'] === 'present' ? $this->summary($employee['id'], $row)['present'] : 0;
            $amount = match ($row['basis']) {
                'month'    => $active === [] ? '0' : $row['amount'],
                'prorated' => bcmul(Money::div(Money::mul($row['amount'], (string) $part), $total), $left, 8),
                'present'  => Money::mul($row['amount'], (string) $days),
                default    => '0', // entered per payroll
            };
            $line = self::line($row['kind'], $row['name'], $row['basis'] === 'present' ? self::days($days) . ' at ' . Money::format($row['amount']) : '', $amount, $row['account_id']) + ['affects_tax' => $row['affects_tax']];
            $lines[] = $line;
            if ($row['in_wage']) {
                $isNow  = $active !== [] && ($row['ends_on'] ?? '9999-12-31') >= min($this->to, end($active)['ends_on'] ?? $this->to);
                $wage   = Money::isZero($wage) || !$isNow || $row['basis'] === 'present' ? $wage : Money::add($wage, $row['amount']);
                $earned = Money::add($earned, $line['amount']);
            }
        }
        $all = $this->summary($employee['id'], ['starts_on' => $this->run['days_from'], 'ends_on' => $this->run['days_to']]);

        return [$lines, ['month' => count($month), 'paid' => $covered, 'present' => $all['present'], 'paid_leave' => $all['paid_leave'], 'unpaid' => $all['absent'] + $all['unpaid_leave'], 'minutes' => $all['minutes']],
            Money::isZero($wage) ? $earned : $wage];
    }

    /** @return array{treatment: string, tax_status: string, tax: string, tax_steps: array<string, string>} */
    private function tax(array $employee, array $contract, array $slip): array
    {
        $profile   = $this->profiles[$employee['id']] ?? null;
        $thisYear  = $profile !== null && (int) $profile['year'] === (int) substr($this->from, 0, 4);
        $treatment = ($profile['treatment'] ?? '') ?: WageTax::BY_CONTRACT[$contract['type']];
        $status    = $profile['status'] ?? '';
        $result    = ['treatment' => $treatment, 'tax_status' => $status, 'tax' => '0.0000', 'tax_steps' => ['method' => 'none']];
        if ($treatment === 'none' || $this->taxTable === null) {
            return $result;
        }
        if ($treatment !== 'participant' && !isset($this->taxTable['statuses'][$status])) {
            $this->issue($employee['id'], $employee['name'], $status === '' ? 'Enter the tax status under Pay Data.' : "The tax table does not know the tax status \"{$status}\".", true);
            return $result;
        }

        $earlier = array_filter($this->earlier[$employee['id']] ?? [], static fn(array $row): bool => $row['treatment'] === $treatment);
        $month   = array_filter($earlier, fn(array $row): bool => $row['period'] === $this->from);
        $add     = static fn(array $rows, string $column): string => Money::add(...array_column($rows, $column));
        $isLast  = substr($this->from, 5, 2) === '12' || ($employee['left_on'] !== null && $employee['left_on'] <= $this->to);
        if ($treatment === 'employee' && $isLast && ($this->run['kind'] === 'regular' || in_array('regular', array_column($month, 'kind'), true))) {
            $months = array_column(array_filter($earlier, static fn(array $row): bool => Money::cmp($row['taxable'], '0') > 0), 'period', 'period');
            $start  = max(substr($employee['joined_on'], 0, 7), substr($this->from, 0, 4) . '-01');
            if (min([...array_map(static fn(string $period): string => substr($period, 0, 7), $months), substr($this->from, 0, 7)]) > $start && (!$thisYear || Money::isZero($profile['prior_net']))) {
                $this->issue($employee['id'], $employee['name'], 'Works here longer this year than there are payslips. Enter the net income and tax from before under Pay Data, or the yearly tax comes out too low.');
            }
            $steps  = WageTax::yearly($this->taxTable, $status, [
                'gross' => Money::add($slip['taxable'], $add($earlier, 'taxable')), 'contributions' => Money::add($slip['contributions'], $add($earlier, 'contributions')), 'withheld' => $add($earlier, 'tax'),
                'months' => count($months + (Money::cmp($slip['taxable'], '0') > 0 ? [$this->from => $this->from] : [])),
            ] + ($thisYear ? ['annualise' => (bool) $profile['annualise'], 'prior_net' => $profile['prior_net'], 'prior_tax' => $profile['prior_tax']] : []));

            return ['tax' => $steps['due'], 'tax_steps' => ['method' => 'yearly'] + $steps] + $result;
        }

        // What was paid earlier in the same month counts together with this
        $income = Money::add($slip['taxable'], $add($month, 'taxable'));
        $before = $add($month, 'tax');
        $tax    = $treatment === 'participant' ? Money::toCurrency(WageTax::progressive($this->taxTable, $income)) : WageTax::monthly($this->taxTable, $status, $income);

        return ['tax' => Money::sub($tax, $before), 'tax_steps' => ['method' => 'monthly', 'income' => $income, 'tax' => $tax, 'withheld' => $before]] + $result;
    }

    /** Attendance and leave within the counted days that fall into a range. */
    private function summary(string $employeeId, array $range): array
    {
        $from = max($this->run['days_from'], $range['starts_on']);
        $to   = min($this->run['days_to'], $range['ends_on'] ?? '9999-12-31');
        $none = ['present' => 0.0, 'absent' => 0.0, 'paid_leave' => 0.0, 'unpaid_leave' => 0.0, 'missing' => 0.0, 'minutes' => 0];
        if ($from > $to) {
            return $none;
        }

        return $this->summaries[$from . $to][$employeeId] ?? ($this->summaries["{$from}{$to}{$employeeId}"] ??= Attendance::summary($this->db, $from, $to, '', $employeeId)[0] ?? $none);
    }

    private static function days(int|float $number): string
    {
        return Money::plain((string) $number) . ((float) $number === 1.0 ? ' day' : ' days');
    }

    private static function line(string $kind, string $label, string $note, string $amount, ?string $account = null): array
    {
        return ['kind' => $kind, 'label' => $label, 'note' => $note, 'amount' => Money::toCurrency($amount), 'employer_amount' => '0.0000', 'account_id' => $account];
    }

    private function issue(?string $id, string $name, string $text, bool $stop = false): void
    {
        $this->issues[] = ['employee_id' => $id, 'name' => $name, 'text' => $text, 'stop' => $stop];
    }
}
