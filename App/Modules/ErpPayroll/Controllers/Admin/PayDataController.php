<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll\Controllers\Admin;

use App\Modules\ErpCore\Money;
use App\Modules\ErpHr\Employees;
use App\Modules\ErpPayroll\PayData;
use App\Modules\ErpPayroll\PaySetup;
use App\Modules\ErpPayroll\WageTax;
use Core\Database\Connection;

/** Tax status, components and social security of each employee. */
class PayDataController extends PayrollController
{
    private const PER_PAGE = 30;

    public function index(): void
    {
        $this->requirePermission('erp.payroll.view');
        $search = $this->query('search');
        $pager  = $this->pager((int) Employees::query('', $search)->totalRows(), self::PER_PAGE);
        $today  = date('Y-m-d');
        $year   = (int) date('Y');

        $this->adminRender('modules/erp-payroll/admin/employees', $pager + [
            'employees' => Employees::query('', $search)->select("erp_employees.id, erp_employees.number, erp_employees.name, erp_employees.job_title, erp_departments.name AS department, c.type, c.salary, c.salary_per,
                    (SELECT t.status FROM erp_pay_tax_profiles t WHERE t.employee_id = erp_employees.id AND t.year <= {$year} ORDER BY t.year DESC LIMIT 1) AS tax_status,
                    (SELECT t.treatment FROM erp_pay_tax_profiles t WHERE t.employee_id = erp_employees.id AND t.year <= {$year} ORDER BY t.year DESC LIMIT 1) AS treatment,
                    (SELECT COUNT(*) FROM erp_pay_assignments a WHERE a.employee_id = erp_employees.id AND a.starts_on <= '{$today}' AND (a.ends_on IS NULL OR a.ends_on >= '{$today}')) AS components")
                ->join('erp_contracts c', "c.employee_id = erp_employees.id AND c.starts_on <= '{$today}' AND (c.ends_on IS NULL OR c.ends_on >= '{$today}')", 'LEFT')
                ->orderBy('erp_employees.name', 'ASC')->limitOffset(self::PER_PAGE, $pager['offset'])->get() ?: [],
            'search' => $search,
        ], 'Pay Data', 'erp-payroll.employees');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.payroll.view');
        $employee = $this->db('erp_employees')->where('id', $id)->whereNull('deleted_at')->get(1) ?: $this->missing('/employees');

        $this->adminRender('modules/erp-payroll/admin/employee', [
            'employee'   => $employee,
            'contracts'  => $this->db('erp_contracts')->where('employee_id', $id)->orderBy('starts_on', 'DESC')->get() ?: [],
            'profiles'   => $this->db('erp_pay_tax_profiles')->where('employee_id', $id)->orderBy('year', 'DESC')->get() ?: [],
            'components' => $this->db('erp_pay_assignments')->select('erp_pay_assignments.*, c.name, c.kind, c.basis')->join('erp_pay_components c', 'c.id = erp_pay_assignments.component_id', 'INNER')
                ->where('erp_pay_assignments.employee_id', $id)->orderBy('c.name', 'ASC')->orderBy('erp_pay_assignments.starts_on', 'DESC')->get() ?: [],
            'schemes'    => $this->schemes(), 'excluded' => $this->excluded($id),
            'slips'      => $this->db('erp_pay_slips')->select('erp_pay_slips.id, erp_pay_slips.gross, erp_pay_slips.tax, erp_pay_slips.net, r.period, r.kind, r.number')->join('erp_pay_runs r', 'r.id = erp_pay_slips.run_id', 'INNER')
                ->where('erp_pay_slips.employee_id', $id)->where('r.status', 'posted')->orderBy('r.period', 'DESC')->orderBy('r.posted_at', 'DESC')->limitOffset(12)->get() ?: [],
        ], $employee['name'], 'erp-payroll.employees');
    }

    public function taxForm(string $id): void
    {
        $this->requirePermission('erp.payroll.manage');
        $this->find('erp_employees', $id);
        $year    = preg_match('/^20\d\d$/D', $this->query('year')) === 1 ? (int) $this->query('year') : (int) date('Y');
        $last    = $this->db('erp_pay_tax_profiles')->where('employee_id', $id)->where('year', $year, '<=')->orderBy('year', 'DESC')->get(1) ?: [];
        $isSame  = $last !== [] && (int) $last['year'] === $year;
        $table   = PaySetup::taxTableOn($this->connection(), "{$year}-12-31");
        $status  = array_map('strval', array_keys($table['statuses'] ?? []));
        $before  = static fn(string $column): string => $isSame && !Money::isZero($last[$column]) ? Money::plain($last[$column]) : '';
        $this->ask(self::URL . "/employees/{$id}/tax", [
            'year'      => ['label' => 'From year', 'type' => 'number', 'value' => $year, 'col' => 'col-md-4', 'attrs' => ['min' => 2000, 'max' => 2100, 'required' => true]],
            'status'    => ['label' => 'Tax status', 'type' => 'select', 'value' => $last['status'] ?? '', 'col' => 'col-md-8', 'options' => ['' => '- Not known -'] + array_combine($status, $status), 'help' => $table === null ? 'There is no tax table for this year. Add one under Payroll Setup first.' : 'As it was on January 1, or on the first day of work.'],
            'treatment' => ['label' => 'How it is taxed', 'type' => 'select', 'value' => $last['treatment'] ?? '', 'options' => ['' => 'As the contract says'] + WageTax::TREATMENTS],
            'annualise' => ['label' => 'Became or stopped being a tax resident this year', 'type' => 'check', 'value' => $isSame && $last['annualise'], 'help' => 'The tax is then worked out as if the income went on for twelve months.'],
            'prior_net' => ['label' => 'Net income earlier this year', 'value' => $before('prior_net'), 'col' => 'col-md-6', 'attrs' => ['inputmode' => 'decimal', 'maxlength' => 30], 'help' => 'From another employer, or paid before you started with this payroll: income less job expenses and contributions.'],
            'prior_tax' => ['label' => 'Tax withheld from it', 'value' => $before('prior_tax'), 'col' => 'col-md-6', 'attrs' => ['inputmode' => 'decimal', 'maxlength' => 30]],
        ]);
    }

    public function saveTax(string $id): void
    {
        $this->act('erp.payroll.manage', 'erp.payroll.tax-status', function (Connection $db) use ($id): array {
            $year = (int) $this->text('year', 4);
            $data = ['status' => $this->text('status', 20), 'treatment' => $this->text('treatment', 12), 'annualise' => $this->box('annualise'), 'prior_net' => $this->number('prior_net', '0'), 'prior_tax' => $this->number('prior_tax', '0')];
            PayData::saveTax($db, $id, $year, $data);

            return ['message' => 'Tax status saved.', 'id' => $id, 'details' => ['year' => $year] + $data];
        });
    }

    public function schemesForm(string $id): void
    {
        $this->requirePermission('erp.payroll.manage');
        $this->find('erp_employees', $id);
        $schemes = $this->schemes();
        $this->ask(self::URL . "/employees/{$id}/schemes", [
            'schemes' => ['label' => 'Takes part in', 'type' => 'checks', 'value' => array_map('strval', array_keys(array_diff_key($schemes, $this->excluded($id)))), 'options' => $schemes, 'help' => 'Untick a scheme the law does not apply to, for example the pension scheme past its age limit.'],
        ]);
    }

    public function saveSchemes(string $id): void
    {
        $this->act('erp.payroll.manage', 'erp.payroll.schemes', function (Connection $db) use ($id): array {
            $ids = array_values(array_filter((array) $this->input->post('schemes', false), 'is_string'));
            PayData::saveSchemes($db, $id, $ids);

            return ['message' => 'Social security saved.', 'id' => $id, 'details' => ['schemes' => $ids]];
        });
    }

    public function componentForm(string $id, string $entryId = ''): void
    {
        $this->requirePermission('erp.payroll.manage');
        $employee   = $this->find('erp_employees', $id);
        $entry      = $entryId === '' ? [] : $this->find('erp_pay_assignments', $entryId);
        $components = $this->db('erp_pay_components')->where('basis', 'once', '<>')->whereNull('deleted_at')->orderBy('name', 'ASC')->get() ?: [];
        $options    = [];
        foreach ($components as $row) {
            $options[$row['id']] = "{$row['name']} (" . strtolower(($row['kind'] === 'deduction' ? 'Deduction, ' : '') . PaySetup::BASES[$row['basis']]) . ')';
        }
        $this->ask(self::URL . "/employees/{$id}/components/" . ($entryId === '' ? 'store' : "{$entryId}/update"), [
            'component_id' => ['label' => 'Component', 'type' => 'select', 'value' => $entry['component_id'] ?? '', 'options' => $options, 'help' => $options === [] ? 'Add allowances and regular deductions under Payroll Setup first.' : ''],
            'amount'       => ['label' => 'Amount', 'value' => isset($entry['amount']) ? Money::plain($entry['amount']) : '', 'attrs' => ['inputmode' => 'decimal', 'maxlength' => 30, 'required' => true]],
            'starts_on'    => ['label' => 'From', 'type' => 'date', 'value' => $entry['starts_on'] ?? max(date('Y-m-01'), $employee['joined_on']), 'col' => 'col-md-6', 'attrs' => ['required' => true]],
            'ends_on'      => ['label' => 'To', 'type' => 'date', 'value' => $entry['ends_on'] ?? '', 'col' => 'col-md-6', 'help' => 'Leave empty for no end.'],
        ], 'Save', $entryId === '' ? 'If the employee already has this component, the earlier amount ends the day before.' : '');
    }

    public function saveComponent(string $id, string $entryId = ''): void
    {
        $this->act('erp.payroll.manage', 'erp.payroll.component', function (Connection $db) use ($id, $entryId): array {
            $data = ['component_id' => $this->pick('component_id') ?? throw new \DomainException('Choose a component.'), 'amount' => $this->amount(), 'starts_on' => $this->text('starts_on'), 'ends_on' => $this->text('ends_on') ?: null];
            PayData::saveComponent($db, $id, $entryId ?: null, $data);

            return ['message' => 'Saved. It counts in payrolls calculated from now on.', 'id' => $id, 'details' => $data];
        });
    }

    public function deleteComponent(string $id, string $entryId): void
    {
        $this->act('erp.payroll.manage', 'erp.payroll.component-delete', static function (Connection $db) use ($id, $entryId): array {
            PayData::deleteComponent($db, $id, $entryId);

            return ['message' => 'Deleted.', 'id' => $id, 'details' => ['entry' => $entryId]];
        });
    }

    /** @return array<string, string> Name by id */
    private function schemes(): array
    {
        return array_column($this->db('erp_pay_schemes')->select('id, name')->whereNull('deleted_at')->orderBy('name', 'ASC')->get() ?: [], 'name', 'id');
    }

    /** @return array<string, string> Ids of the schemes somebody does not take part in, as keys */
    private function excluded(string $employeeId): array
    {
        return array_column($this->db('erp_pay_exclusions')->select('scheme_id')->where('employee_id', $employeeId)->get() ?: [], 'scheme_id', 'scheme_id');
    }
}
