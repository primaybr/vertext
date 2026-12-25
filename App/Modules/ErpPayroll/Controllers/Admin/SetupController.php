<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Money;
use App\Modules\ErpPayroll\PaySetup;
use Core\Database\Connection;
use Core\Model;

/** Pay components, social security schemes and tax tables. */
class SetupController extends PayrollController
{
    private const PERMISSION = 'erp.payroll.settings';

    public function index(): void
    {
        $this->requirePermission(self::PERMISSION);
        $rates = [];
        foreach ($this->db('erp_pay_scheme_rates')->orderBy('valid_from', 'DESC')->get() ?: [] as $rate) {
            $rates[$rate['scheme_id']][] = $rate;
        }
        $this->adminRender('modules/erp-payroll/admin/setup', [
            'components' => $this->db('erp_pay_components')->select('erp_pay_components.*, a.code AS account_code, a.name AS account')->join('erp_accounts a', 'a.id = erp_pay_components.account_id', 'LEFT')
                ->whereNull('erp_pay_components.deleted_at')->orderBy('erp_pay_components.kind', 'DESC')->orderBy('erp_pay_components.name', 'ASC')->get() ?: [],
            'schemes'    => $this->db('erp_pay_schemes')->whereNull('deleted_at')->orderBy('name', 'ASC')->get() ?: [], 'rates' => $rates,
            'taxes'      => $this->db('erp_pay_tax_tables')->select('id, valid_from, source')->orderBy('valid_from', 'DESC')->get() ?: [],
            'isEmpty'    => !$this->db('erp_pay_schemes')->select('id')->get(1) && !$this->db('erp_pay_tax_tables')->select('id')->get(1),
        ], 'Payroll Setup', 'erp-payroll.setup');
    }

    public function presetForm(): void
    {
        $this->requirePermission(self::PERMISSION);
        $presets = PaySetup::presets();
        $preset  = PaySetup::preset((string) array_key_first($presets));
        $this->ask(self::URL . '/setup/preset', [
            'preset' => ['label' => 'Preset', 'type' => 'select', 'options' => $presets],
            'risk'   => ['label' => 'Risk class for work accidents', 'type' => 'select', 'options' => $preset['risks'], 'help' => 'BPJS Ketenagakerjaan sets it by the kind of business.'],
        ], 'Fill In', "The figures were checked on {$preset['checked_on']}; each names its source. Let somebody who knows payroll check them, and the first payslips, before you pay by them.");
    }

    public function loadPreset(): void
    {
        $this->act(self::PERMISSION, 'erp.payroll.preset', function (Connection $db): array {
            $data = ['preset' => $this->text('preset', 30), 'risk' => $this->text('risk', 10)];
            PaySetup::loadPreset($db, $data['preset'], $data['risk']);

            return ['message' => 'Social security and tax tables filled in.', 'details' => $data];
        });
    }

    // -- Components --------------------------------------------------------------------

    public function componentForm(string $id = ''): void
    {
        $this->requirePermission(self::PERMISSION);
        $row      = $id === '' ? ['affects_tax' => true, 'in_wage' => false] : $this->find('erp_pay_components', $id);
        $accounts = ['' => 'Salaries, as set in Accounting'];
        foreach ($this->db('erp_accounts')->select('id, code, name, category')->where('is_active', 1)->orderBy('code', 'ASC')->get() ?: [] as $account) {
            if (!in_array($account['category'], Accounts::CONTROL, true)) {
                $accounts[$account['id']] = "{$account['code']} {$account['name']}";
            }
        }
        $this->ask($this->target('components', $id), $this->codeAndName($row) + [
            'kind'        => ['label' => 'Kind', 'type' => 'select', 'value' => $row['kind'] ?? 'earning', 'col' => 'col-md-4', 'options' => PaySetup::KINDS],
            'basis'       => ['label' => 'Paid', 'type' => 'select', 'value' => $row['basis'] ?? 'month', 'col' => 'col-md-8', 'options' => PaySetup::BASES],
            'account_id'  => ['label' => 'Booked to', 'type' => 'select', 'value' => $row['account_id'] ?? '', 'options' => $accounts, 'help' => 'A deduction needs an account, for example the one for loans to employees.'],
            'affects_tax' => ['label' => 'Counts for income tax', 'type' => 'check', 'value' => $row['affects_tax'], 'help' => 'An earning is taxed. A deduction lowers the taxable income of the year, like zakat or a pension contribution paid through the company.'],
            'in_wage'     => ['label' => 'Part of the wage for social security', 'type' => 'check', 'value' => $row['in_wage'], 'help' => 'For fixed allowances.'],
        ]);
    }

    public function saveComponent(string $id = ''): void
    {
        $this->act(self::PERMISSION, 'erp.payroll.component' . ($id === '' ? '-create' : '-update'), function (Connection $db) use ($id): array {
            $data = ['code' => $this->code('code'), 'name' => $this->text('name', 100), 'kind' => $this->text('kind'), 'basis' => $this->text('basis'), 'affects_tax' => $this->box('affects_tax'), 'in_wage' => $this->box('in_wage'), 'account_id' => $this->pick('account_id')];

            return ['message' => "\"{$data['name']}\" saved.", 'id' => PaySetup::saveComponent($db, $id ?: null, $data), 'details' => $data];
        });
    }

    public function deleteComponent(string $id): void
    {
        $this->trash('erp_pay_components', 'erp.payroll.component-trash', $id, static fn(Connection $db) => PaySetup::checkComponentUnused($db, $id));
    }

    // -- Social security ---------------------------------------------------------------

    public function schemeForm(string $id = ''): void
    {
        $this->requirePermission(self::PERMISSION);
        $row = $id === '' ? ['is_taxable' => false, 'is_deductible' => false] : $this->find('erp_pay_schemes', $id);
        $this->ask($this->target('schemes', $id), $this->codeAndName($row) + [
            'is_taxable'    => ['label' => 'What the company pays is taxed as income of the employee', 'type' => 'check', 'value' => $row['is_taxable']],
            'is_deductible' => ['label' => 'What the employee pays lowers the taxable income of the year', 'type' => 'check', 'value' => $row['is_deductible']],
        ]);
    }

    public function saveScheme(string $id = ''): void
    {
        $this->act(self::PERMISSION, 'erp.payroll.scheme' . ($id === '' ? '-create' : '-update'), function (Connection $db) use ($id): array {
            $data = ['code' => $this->code('code'), 'name' => $this->text('name', 100), 'is_taxable' => $this->box('is_taxable'), 'is_deductible' => $this->box('is_deductible')];
            if ($data['name'] === '') {
                throw new \DomainException('The name is required.');
            }
            if ($id === '') {
                $id = (string) Model::on($db, 'erp_pay_schemes')->save($data);
            } elseif (Model::on($db, 'erp_pay_schemes')->where('id', $id)->whereNull('deleted_at')->update($data) !== 1) {
                throw new \DomainException('This scheme no longer exists.');
            }

            return ['message' => "\"{$data['name']}\" saved.", 'id' => $id, 'details' => $data];
        });
    }

    public function deleteScheme(string $id): void
    {
        $this->trash('erp_pay_schemes', 'erp.payroll.scheme-trash', $id);
    }

    public function rateForm(string $id): void
    {
        $this->requirePermission(self::PERMISSION);
        $this->find('erp_pay_schemes', $id);
        $last  = $this->db('erp_pay_scheme_rates')->where('scheme_id', $id)->orderBy('valid_from', 'DESC')->get(1) ?: [];
        $value = static fn(string $column): string => isset($last[$column]) ? Money::plain($last[$column]) : '';
        $field = static fn(string $label, string $value, bool $needed): array => ['label' => $label, 'value' => $value, 'col' => 'col-md-6', 'attrs' => ['inputmode' => 'decimal', 'maxlength' => 30, 'required' => $needed]];
        $this->ask(self::URL . "/setup/schemes/{$id}/rate", [
            'valid_from'    => ['label' => 'Valid from', 'type' => 'date', 'value' => date('Y-m-01'), 'attrs' => ['required' => true], 'help' => 'The rate on the first of a month counts for the whole month. A rate from the same day is replaced.'],
            'employer_rate' => $field('Company pays, percent', $value('employer_rate'), true),
            'employee_rate' => $field('Employee pays, percent', $value('employee_rate'), true),
            'wage_min'      => $field('Lowest wage it is counted on', $value('wage_min'), false),
            'wage_max'      => $field('Highest wage it is counted on', $value('wage_max'), false),
            'source'        => ['label' => 'Source', 'attrs' => ['maxlength' => 255], 'help' => 'The regulation or letter, so that others can check it.'],
        ]);
    }

    public function saveRate(string $id): void
    {
        $this->act(self::PERMISSION, 'erp.payroll.rate', function (Connection $db) use ($id): array {
            $data = ['valid_from' => $this->text('valid_from'), 'employer_rate' => $this->amount('employer_rate'), 'employee_rate' => $this->amount('employee_rate'), 'wage_min' => $this->number('wage_min'), 'wage_max' => $this->number('wage_max'), 'source' => $this->text('source')];
            PaySetup::saveRate($db, $id, $data);

            return ['message' => 'Rate saved.', 'id' => $id, 'details' => $data];
        });
    }

    public function deleteRate(string $id): void
    {
        $this->act(self::PERMISSION, 'erp.payroll.rate-delete', static function (Connection $db) use ($id): array {
            Model::on($db, 'erp_pay_scheme_rates')->where('id', $id)->delete();

            return ['message' => 'Rate deleted.', 'id' => $id];
        });
    }

    // -- Income tax --------------------------------------------------------------------

    public function taxForm(string $id = ''): void
    {
        $this->requirePermission(self::PERMISSION);
        // A new one starts as a copy of the latest
        $row  = $id === '' ? ($this->db('erp_pay_tax_tables')->orderBy('valid_from', 'DESC')->get(1) ?: []) : $this->find('erp_pay_tax_tables', $id);
        $data = isset($row['data']) ? json_decode($row['data'], true) : ['statuses' => [], 'monthly' => [], 'brackets' => [], 'expense_rate' => '0', 'expense_month' => '0', 'round_down' => '1'];
        // Without thousands separators, since these can be spaces, which separate the columns here
        $plain  = static fn(string $value): string => str_replace((string) Company::current()['thousands_separator'], '', Money::plain($value));
        $line   = static fn(array $row): string => ($row[0] === null ? 'above' : $plain($row[0])) . ' ' . $plain($row[1]);
        $months = $statuses = [];
        foreach ($data['monthly'] as $category => $rows) {
            $months = [...$months, ...array_map(static fn(array $row): string => "{$category} " . $line($row), $rows)];
        }
        foreach ($data['statuses'] as $code => $status) {
            $statuses[] = "{$code} {$status['category']} " . $plain($status['allowance']);
        }
        $number = static fn(string $label, string $value): array => ['label' => $label, 'value' => $plain($value), 'col' => 'col-md-4', 'attrs' => ['inputmode' => 'decimal', 'maxlength' => 30, 'required' => true]];

        $this->ask($this->target('taxes', $id), [
            'valid_from'    => ['label' => 'Valid from', 'type' => 'date', 'value' => $id === '' ? date('Y-01-01', (int) strtotime('+1 year')) : $row['valid_from'], 'col' => 'col-md-4', 'attrs' => ['required' => true]],
            'source'        => ['label' => 'Source', 'value' => $id === '' ? '' : $row['source'], 'col' => 'col-md-8', 'attrs' => ['maxlength' => 255]],
            'statuses'      => ['label' => 'Tax statuses', 'type' => 'textarea', 'rows' => 8, 'value' => implode("\n", $statuses), 'col' => 'col-md-6', 'help' => 'One per line: status, monthly table, tax-free income per year.'],
            'brackets'      => ['label' => 'Yearly rates', 'type' => 'textarea', 'rows' => 8, 'value' => implode("\n", array_map($line, $data['brackets'])), 'col' => 'col-md-6', 'help' => 'One per line: income up to, percent. The last line starts with "above".'],
            'monthly'       => ['label' => 'Monthly rates', 'type' => 'textarea', 'rows' => 12, 'value' => implode("\n", $months), 'help' => 'One per line: table, income of the month up to, percent. The last line of each table has "above" as its limit.'],
            'expense_rate'  => $number('Job expenses, percent', $data['expense_rate']),
            'expense_month' => $number('At most, per month', $data['expense_month']),
            'round_down'    => $number('Round taxable income down to', $data['round_down']),
        ], 'Save', $id === '' ? 'This starts as a copy of the latest table.' : 'Payrolls that are booked keep their tax. A change shows in the yearly settlement.');
    }

    public function saveTax(string $id = ''): void
    {
        $this->act(self::PERMISSION, 'erp.payroll.tax-table', function (Connection $db) use ($id): array {
            $row  = static fn(string $limit, string $rate): array => [strtolower($limit) === 'above' ? null : Money::parse($limit), Money::parse($rate)];
            $data = ['statuses' => [], 'monthly' => [], 'brackets' => [], 'expense_rate' => $this->amount('expense_rate'), 'expense_month' => $this->amount('expense_month'), 'round_down' => $this->amount('round_down')];
            foreach ($this->table('statuses', 3) as [$code, $category, $allowance]) {
                if (isset($data['statuses'][$code])) {
                    throw new \DomainException("\"{$code}\" is there twice.");
                }
                $data['statuses'][$code] = ['allowance' => Money::parse($allowance), 'category' => $category];
            }
            foreach ($this->table('monthly', 3) as [$category, $limit, $rate]) {
                $data['monthly'][$category][] = $row($limit, $rate);
            }
            foreach ($this->table('brackets', 2) as [$limit, $rate]) {
                $data['brackets'][] = $row($limit, $rate);
            }
            $from = $this->text('valid_from');

            return ['message' => 'Tax table saved.', 'id' => PaySetup::saveTaxTable($db, $id ?: null, $from, $this->text('source'), $data), 'details' => ['valid_from' => $from]];
        });
    }

    public function deleteTax(string $id): void
    {
        $this->act(self::PERMISSION, 'erp.payroll.tax-table-delete', static function (Connection $db) use ($id): array {
            Model::on($db, 'erp_pay_tax_tables')->where('id', $id)->delete();

            return ['message' => 'Tax table deleted.', 'id' => $id];
        });
    }

    /** The lines of a text field, each with the same number of columns. @return list<list<string>> */
    private function table(string $field, int $columns): array
    {
        $rows = [];
        foreach (preg_split('/\R/', $this->text($field, 20000)) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $row = preg_split('/\s+/', trim($line));
            if (count($row) !== $columns) {
                throw new \DomainException('"' . trim($line) . "\" should have {$columns} parts with a space between them, and numbers without spaces.");
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function target(string $path, string $id): string
    {
        return self::URL . "/setup/{$path}/" . ($id === '' ? 'store' : "{$id}/update");
    }

    private function codeAndName(array $row): array
    {
        return [
            'code' => ['label' => 'Code', 'value' => $row['code'] ?? '', 'col' => 'col-md-4', 'attrs' => ['maxlength' => 20, 'required' => true]],
            'name' => ['label' => 'Name on the payslip', 'value' => $row['name'] ?? '', 'col' => 'col-md-8', 'attrs' => ['maxlength' => 100, 'required' => true]],
        ];
    }

    /** @param (callable(Connection): void)|null $check Throws when it is still needed */
    private function trash(string $table, string $action, string $id, ?callable $check = null): never
    {
        $this->act(self::PERMISSION, $action, static function (Connection $db) use ($table, $id, $check): array {
            if ($check !== null) {
                $check($db);
            }
            Model::on($db, $table)->where('id', $id)->whereNull('deleted_at')->update(['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()]);

            return ['message' => 'Moved to the trash.', 'id' => $id];
        });
    }
}
