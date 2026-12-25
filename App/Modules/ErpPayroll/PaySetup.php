<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/** Pay components, social security schemes and tax tables, the last two with the day each version starts. */
final class PaySetup
{
    public const KINDS = ['earning' => 'Earning', 'deduction' => 'Deduction'];
    public const BASES = [
        'month'    => 'The same every month',
        'prorated' => 'Per month, less for unpaid days and part of a month',
        'present'  => 'Per day at work',
        'once'     => 'Entered in a payroll when it applies',
    ];

    /**
     * @param array{code: string, name: string, kind: string, basis: string, affects_tax: int, in_wage: int, account_id: ?string} $data
     * @throws \DomainException The message is meant for the user
     */
    public static function saveComponent(Connection $db, ?string $id, array $data): string
    {
        Tx::require($db);
        if ($data['name'] === '') {
            throw new \DomainException('The name is required.');
        }
        if (!isset(self::KINDS[$data['kind']], self::BASES[$data['basis']])) {
            throw new \DomainException('Choose the kind of component and how it is paid.');
        }
        if ($data['kind'] === 'deduction') {
            $data['in_wage'] = 0;
        }
        if ($data['account_id'] === null && $data['kind'] === 'deduction') {
            throw new \DomainException('Choose the account a deduction is booked to, for example the one for loans to employees.');
        }
        if ($data['account_id'] !== null) {
            $account = Model::on($db, 'erp_accounts')->where('id', $data['account_id'])->where('is_active', 1)->get(1);
            if (!$account || in_array($account['category'], Accounts::CONTROL, true)) {
                throw new \DomainException('Choose another account. Receivables and payables need a contact for each entry.');
            }
        }
        if ($id === null) {
            return (string) Model::on($db, 'erp_pay_components')->save($data);
        }
        $before = Model::on($db, 'erp_pay_components')->where('id', $id)->whereNull('deleted_at')->get(1) ?: throw new \DomainException('This component no longer exists.');
        if (($data['kind'] !== $before['kind'] || $data['basis'] !== $before['basis']) && self::isUsed($db, $id)) {
            throw new \DomainException('This component is in use. Add a new one instead of changing its kind or how it is paid.');
        }
        Model::on($db, 'erp_pay_components')->where('id', $id)->update($data);

        return $id;
    }

    /** @throws \DomainException When somebody still gets it */
    public static function checkComponentUnused(Connection $db, string $id): void
    {
        if (Model::on($db, 'erp_pay_assignments')->select('id')->where('component_id', $id)->whereRaw('(ends_on IS NULL OR ends_on >= :today)', [':today' => date('Y-m-d')])->get(1) || self::inOpenRun($db, $id)) {
            throw new \DomainException('Employees still have this component. End it there first.');
        }
    }

    /**
     * Add a version of a scheme's rates, or replace the one that starts on the same day.
     *
     * @param array{valid_from: string, employer_rate: string, employee_rate: string, wage_min: ?string, wage_max: ?string, source: string} $data
     * @throws \DomainException The message is meant for the user
     */
    public static function saveRate(Connection $db, string $schemeId, array $data): void
    {
        Tx::require($db);
        Period::checkDate($data['valid_from']);
        foreach (['employer_rate', 'employee_rate'] as $rate) {
            if (Money::cmp($data[$rate], '0') < 0 || Money::cmp($data[$rate], '100') > 0) {
                throw new \DomainException('Rates are between 0 and 100 percent.');
            }
        }
        if (Money::cmp($data['wage_min'] ?? '0', '0') < 0 || ($data['wage_max'] !== null && Money::cmp($data['wage_max'], $data['wage_min'] ?? '0') < 0)) {
            throw new \DomainException('The highest wage cannot be below the lowest, and neither can be negative.');
        }
        Model::on($db, 'erp_pay_schemes')->select('id')->where('id', $schemeId)->whereNull('deleted_at')->get(1) ?: throw new \DomainException('This scheme no longer exists.');
        Model::on($db, 'erp_pay_scheme_rates')->where('scheme_id', $schemeId)->where('valid_from', $data['valid_from'])->delete();
        Model::on($db, 'erp_pay_scheme_rates')->save($data + ['scheme_id' => $schemeId]);
    }

    /** Schemes with the rates that apply on a day; those without any yet are left out. @return array<string, array> By id */
    public static function schemesOn(Connection $db, string $date): array
    {
        $db->query('SELECT DISTINCT ON (s.id) s.*, r.employer_rate, r.employee_rate, r.wage_min, r.wage_max, r.valid_from FROM erp_pay_schemes s
                    JOIN erp_pay_scheme_rates r ON r.scheme_id = s.id AND r.valid_from <= :date WHERE s.deleted_at IS NULL ORDER BY s.id, r.valid_from DESC');
        $db->arrayBind([':date' => $date]);
        $schemes = array_column($db->resultSet() ?: [], null, 'id');
        uasort($schemes, static fn(array $a, array $b): int => $a['name'] <=> $b['name']);

        return $schemes;
    }

    /** The tax table that applies on a day, or null. */
    public static function taxTableOn(Connection $db, string $date): ?array
    {
        $row = Model::on($db, 'erp_pay_tax_tables')->where('valid_from', $date, '<=')->orderBy('valid_from', 'DESC')->get(1);

        return $row ? json_decode($row['data'], true) : null;
    }

    public static function saveTaxTable(Connection $db, ?string $id, string $validFrom, string $source, array $data): string
    {
        Tx::require($db);
        Period::checkDate($validFrom);
        self::checkTaxTable($data);
        $row = ['valid_from' => $validFrom, 'source' => $source, 'data' => json_encode($data, JSON_THROW_ON_ERROR)];
        $same = Model::on($db, 'erp_pay_tax_tables')->select('id')->where('valid_from', $validFrom)->get(1);
        if ($same && $same['id'] !== $id) {
            throw new \DomainException('There is a tax table from this day already. Edit that one.');
        }
        if ($id === null) {
            return (string) Model::on($db, 'erp_pay_tax_tables')->save($row);
        }
        if (Model::on($db, 'erp_pay_tax_tables')->where('id', $id)->update($row) !== 1) {
            throw new \DomainException('This tax table no longer exists.');
        }

        return $id;
    }

    /** @throws \DomainException When payroll could not calculate with it */
    private static function checkTaxTable(array $data): void
    {
        if ($data['statuses'] === []) {
            throw new \DomainException('Enter at least one tax status.');
        }
        foreach ($data['statuses'] as $code => $status) {
            if (empty($data['monthly'][$status['category']])) {
                throw new \DomainException("\"{$code}\" uses the monthly table \"{$status['category']}\", which is empty.");
            }
        }
        foreach ([...array_values($data['monthly']), $data['brackets']] as $rows) {
            $last = '-1';
            foreach ($rows as $i => [$to, $rate]) {
                if (($to === null) !== ($i === count($rows) - 1)) {
                    throw new \DomainException('Each table ends with one row "above" for everything higher.');
                }
                if (($to !== null && Money::cmp($to, $last) <= 0) || Money::cmp($rate, '0') < 0 || Money::cmp($rate, '100') > 0) {
                    throw new \DomainException('The limits in a table have to rise, and rates are between 0 and 100 percent.');
                }
                $last = (string) $to;
            }
            if ($rows === []) {
                throw new \DomainException('The yearly table is empty.');
            }
        }
        if (Money::cmp($data['round_down'], '0') <= 0 || Money::cmp($data['expense_rate'], '0') < 0 || Money::cmp($data['expense_month'], '0') < 0) {
            throw new \DomainException('Job expenses cannot be negative, and the rounding has to be 1 or more.');
        }
    }

    /** @return array<string, string> Preset key => label */
    public static function presets(): array
    {
        $presets = [];
        foreach (glob(__DIR__ . '/Presets/*.json') ?: [] as $file) {
            $presets[basename($file, '.json')] = self::preset(basename($file, '.json'))['label'];
        }

        return $presets;
    }

    public static function preset(string $key): array
    {
        return json_decode((string) file_get_contents(__DIR__ . "/Presets/{$key}.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Fill in schemes and tax table where there are none yet. $risk is the company's rate for work accidents. */
    public static function loadPreset(Connection $db, string $key, string $risk): void
    {
        Tx::require($db);
        if (!isset(self::presets()[$key])) {
            throw new \DomainException('Choose a preset.');
        }
        $preset = self::preset($key);
        if (!isset($preset['risks'][$risk])) {
            throw new \DomainException('Choose the risk class for work accidents.');
        }
        $db->query('LOCK TABLE erp_pay_schemes, erp_pay_tax_tables IN SHARE ROW EXCLUSIVE MODE');
        $db->execute();
        if (Model::on($db, 'erp_pay_schemes')->select('id')->get(1) || Model::on($db, 'erp_pay_tax_tables')->select('id')->get(1)) {
            throw new \DomainException('There are schemes or tax tables already, also in the trash.');
        }
        foreach ($preset['schemes'] as $scheme) {
            $id = (string) Model::on($db, 'erp_pay_schemes')->save(['code' => $scheme['code'], 'name' => $scheme['name'], 'is_taxable' => $scheme['is_taxable'] ? 1 : 0, 'is_deductible' => $scheme['is_deductible'] ? 1 : 0]);
            foreach ($scheme['rates'] as $rate) {
                self::saveRate($db, $id, ['employer_rate' => $rate['employer_rate'] === 'risk' ? $risk : $rate['employer_rate']] + $rate + ['wage_min' => null]);
            }
        }
        self::saveTaxTable($db, null, $preset['tax']['valid_from'], $preset['tax']['source'], $preset['tax']['data']);
    }

    private static function isUsed(Connection $db, string $id): bool
    {
        return Model::on($db, 'erp_pay_assignments')->select('id')->where('component_id', $id)->get(1) || self::inOpenRun($db, $id);
    }

    private static function inOpenRun(Connection $db, string $id): bool
    {
        return (bool) Model::on($db, 'erp_pay_extras')->select('erp_pay_extras.id')->join('erp_pay_runs', 'erp_pay_runs.id = erp_pay_extras.run_id', 'INNER')
            ->where('erp_pay_extras.component_id', $id)->whereIn(['erp_pay_runs.status' => ['draft', 'pending']])->get(1);
    }
}
