<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll;

use App\Modules\ErpCore\Money;

/**
 * Income tax withheld from wages, as PMK 168/2023 describes it: a flat rate on what is earned
 * in a month, and in the last month the tax of the whole year less what was already withheld.
 *
 * Everything that changes with the law is in the table, see Presets/indonesia.json.
 */
final class WageTax
{
    /** How somebody is taxed, by default derived from the type of contract */
    public const TREATMENTS = [
        'employee'    => 'Employee: monthly rate, settled at the end of the year',
        'casual'      => 'Casual worker paid monthly: monthly rate only',
        'participant' => 'Intern: yearly rates on what is paid in a month',
        'none'        => 'No tax is withheld',
    ];

    public const BY_CONTRACT = ['permanent' => 'employee', 'fixed' => 'employee', 'probation' => 'employee', 'casual' => 'casual', 'intern' => 'participant'];

    /** The tax on the income of one month. */
    public static function monthly(array $table, string $status, string $gross): string
    {
        return Money::toCurrency(self::percent($gross, self::rate($table['monthly'][$table['statuses'][$status]['category']], $gross)));
    }

    /** Tax by brackets, each rate on its own part of the income. */
    public static function progressive(array $table, string $income): string
    {
        $tax  = '0';
        $from = '0';
        foreach ($table['brackets'] as [$to, $rate]) {
            if (Money::cmp($income, $from) <= 0) {
                break;
            }
            $part = Money::sub($to === null || Money::cmp($income, $to) < 0 ? $income : $to, $from);
            $tax  = Money::add($tax, self::percent($part, $rate));
            $from = (string) $to;
        }

        return $tax;
    }

    /**
     * Settle the year.
     *
     * @param array{gross: string, contributions: string, withheld: string, months: int, annualise?: bool, prior_net?: string, prior_tax?: string} $year
     *        "contributions" are what the employee paid for pension and the like; "months" those with income here;
     *        "annualise" when the employee became or stopped being resident during the year;
     *        "prior" is income of the same year from before, with the tax on it
     * @return array<string, string> Every step, for the payslip; "due" is negative when too much was withheld
     */
    public static function yearly(array $table, string $status, array $year): array
    {
        $months  = max(1, $year['months']);
        $expense = self::percent($year['gross'], $table['expense_rate']);
        $most    = Money::mul($table['expense_month'], (string) $months);
        $expense = Money::toCurrency(Money::cmp($expense, $most) > 0 ? $most : $expense);
        $net     = Money::sub(Money::sub($year['gross'], $expense), $year['contributions']);
        $total   = Money::add($net, $year['prior_net'] ?? '0');
        $scaled  = !empty($year['annualise']);
        if ($scaled) {
            $total = Money::div(Money::mul($total, '12'), (string) $months);
        }

        $allowance = $table['statuses'][$status]['allowance'];
        $taxable   = Money::sub($total, $allowance);
        $taxable   = Money::cmp($taxable, '0') <= 0 ? '0.0000' : Money::mul(bcdiv($taxable, $table['round_down'], 0), $table['round_down']);
        $tax       = self::progressive($table, $taxable);
        if ($scaled) {
            $tax = Money::div(Money::mul($tax, (string) $months), '12');
        }
        $tax = Money::toCurrency($tax);

        return [
            'gross' => $year['gross'], 'expense' => $expense, 'contributions' => $year['contributions'], 'net' => $net, 'prior_net' => $year['prior_net'] ?? '0', 'total' => $total, 'allowance' => $allowance,
            'taxable' => $taxable, 'tax' => $tax, 'prior_tax' => $year['prior_tax'] ?? '0', 'withheld' => $year['withheld'], 'due' => Money::sub(Money::sub($tax, $year['prior_tax'] ?? '0'), $year['withheld']),
        ];
    }

    /** $rate percent of an amount, not rounded to the currency yet. */
    public static function percent(string $amount, string $rate): string
    {
        return Money::div(Money::mul($amount, $rate, 8), '100');
    }

    /** The rate of the row an amount falls in; a row includes its upper limit. */
    private static function rate(array $rows, string $amount): string
    {
        foreach ($rows as [$to, $rate]) {
            if ($to === null || Money::cmp($amount, $to) <= 0) {
                return $rate;
            }
        }

        throw new \LogicException('The tax table has no last row.');
    }
}
