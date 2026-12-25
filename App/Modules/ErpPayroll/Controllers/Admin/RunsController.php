<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpHr\Employees;
use App\Modules\ErpPayroll\PaySetup;
use App\Modules\ErpPayroll\Runs;
use Core\Database\Connection;

/** Payrolls: prepare, submit, pay, reverse. The approval itself is given under ERP > Approvals. */
class RunsController extends PayrollController
{
    private const PER_PAGE = 24;

    public function index(): void
    {
        $this->requirePermission('erp.payroll.view');
        $pager = $this->pager((int) $this->db('erp_pay_runs')->totalRows(), self::PER_PAGE);

        $this->adminRender('modules/erp-payroll/admin/runs', $pager + [
            'runs' => $this->db('erp_pay_runs')->select("erp_pay_runs.*, (SELECT COUNT(*) FROM erp_pay_slips s WHERE s.run_id = erp_pay_runs.id) AS people, (SELECT p.paid_on FROM erp_pay_payments p WHERE p.run_id = erp_pay_runs.id AND p.status = 'posted') AS paid_on")
                ->orderBy('erp_pay_runs.period', 'DESC')->orderBy('erp_pay_runs.created_at', 'DESC')->limitOffset(self::PER_PAGE, $pager['offset'])->get() ?: [],
            'isOpen'  => (bool) $this->db('erp_pay_runs')->select('id')->whereIn(['status' => ['draft', 'pending']])->get(1),
            'isReady' => PaySetup::taxTableOn($this->connection(), date('Y-m-d')) !== null,
        ], 'Payrolls', 'erp-payroll.dashboard');
    }

    public function form(): void
    {
        $this->requirePermission('erp.payroll.manage');
        $next = Runs::suggest($this->connection());
        $this->ask(self::URL . '/store', [
            'kind'      => ['label' => 'Kind', 'type' => 'select', 'options' => Runs::KINDS, 'help' => 'An extra payment only has what you add to it, such as a holiday allowance. The days below do not matter for it.'],
            'period'    => ['label' => 'Month', 'type' => 'month', 'value' => $next['period'], 'col' => 'col-md-6', 'attrs' => ['required' => true]],
            'booked_on' => ['label' => 'Booking date', 'type' => 'date', 'value' => $next['booked_on'], 'col' => 'col-md-6', 'attrs' => ['required' => true]],
            'days_from' => ['label' => 'Count days from', 'type' => 'date', 'value' => $next['days_from'], 'col' => 'col-md-6', 'attrs' => ['readonly' => $next['follows']], 'help' => $next['follows'] ? 'The day after the last payroll.' : ''],
            'days_to'   => ['label' => 'to', 'type' => 'date', 'value' => $next['days_to'], 'col' => 'col-md-6'],
            'note'      => ['label' => 'Note', 'attrs' => ['maxlength' => 255]],
        ], 'Calculate', 'Salaries are paid for the whole month. Attendance and unpaid leave are taken from the days counted; later days follow in the next payroll.');
    }

    public function store(): void
    {
        $this->act('erp.payroll.manage', 'erp.payroll.create', function (Connection $db): array {
            $data = ['kind' => $this->text('kind'), 'period' => $this->text('period'), 'booked_on' => $this->text('booked_on'), 'days_from' => $this->text('days_from'), 'days_to' => $this->text('days_to'), 'note' => $this->text('note')];
            $id   = Runs::create($db, $data);

            return ['message' => 'Payroll calculated. Check it, then submit it for approval.', 'id' => $id, 'details' => ['period' => $data['period'], 'kind' => $data['kind']], 'redirect' => self::URL . "/runs/{$id}"];
        });
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.payroll.view');
        $run     = $this->run($id);
        $payment = Runs::payment($this->connection(), $id);

        $this->adminRender('modules/erp-payroll/admin/run', [
            'run'     => $run, 'title' => Runs::title($run), 'issues' => json_decode($run['issues'], true),
            'slips'   => $this->db('erp_pay_slips')->where('run_id', $id)->orderBy('employee_name', 'ASC')->get() ?: [],
            'extras'  => $this->db('erp_pay_extras')->select('erp_pay_extras.*, e.name AS employee, c.name AS component, c.kind')->join('erp_employees e', 'e.id = erp_pay_extras.employee_id', 'INNER')
                ->join('erp_pay_components c', 'c.id = erp_pay_extras.component_id', 'INNER')->where('erp_pay_extras.run_id', $id)->orderBy('e.name', 'ASC')->orderBy('c.name', 'ASC')->get() ?: [],
            'payment' => $payment, 'payments' => $this->db('erp_pay_payments')->select('erp_pay_payments.*, a.code, a.name AS account')->join('erp_accounts a', 'a.id = erp_pay_payments.account_id', 'INNER')
                ->where('erp_pay_payments.run_id', $id)->orderBy('erp_pay_payments.created_at', 'ASC')->get() ?: [],
            'journalUrl' => $run['journal_id'] !== null && Auth::can('erp.accounting.view') ? "{$this->baseUrl}/admin/erp/accounting/journals/{$run['journal_id']}" : null,
        ], Runs::title($run), 'erp-payroll.dashboard');
    }

    public function change(string $id, string $action): void
    {
        $this->act('erp.payroll.manage', "erp.payroll.{$action}", static function (Connection $db) use ($id, $action): array {
            switch ($action) {
                case 'refresh':
                    Runs::refresh($db, $id);
                    return ['message' => 'Calculated again.', 'id' => $id];
                case 'submit':
                    Runs::submit($db, $id, Auth::id());
                    return ['message' => 'Submitted. It is booked once it is approved.', 'id' => $id];
                case 'withdraw':
                    Runs::withdraw($db, $id);
                    return ['message' => 'Back to draft.', 'id' => $id];
                default:
                    Runs::delete($db, $id);
                    return ['message' => 'Draft deleted.', 'id' => $id, 'redirect' => self::URL];
            }
        });
    }

    public function extraForm(string $id): void
    {
        $this->requirePermission('erp.payroll.manage');
        $run        = $this->find('erp_pay_runs', $id);
        $first      = $run['days_from'] === null ? $run['period'] : min($run['period'], $run['days_from']);
        $people     = Employees::during($this->connection(), $first, date('Y-m-t', (int) strtotime($run['period'])));
        $components = $this->db('erp_pay_components')->where('basis', 'once')->whereNull('deleted_at')->orderBy('name', 'ASC')->get() ?: [];
        $this->ask(self::URL . "/runs/{$id}/extra", [
            'employee_id'  => ['label' => 'Employee', 'type' => 'select', 'options' => array_column(array_map(static fn(array $e): array => ['id' => $e['id'], 'label' => "{$e['name']} ({$e['number']})"], $people), 'label', 'id')],
            'component_id' => ['label' => 'For', 'type' => 'select', 'col' => 'col-md-6', 'options' => array_column(array_map(static fn(array $c): array => ['id' => $c['id'], 'label' => $c['name'] . ($c['kind'] === 'deduction' ? ' (deduction)' : '')], $components), 'label', 'id')],
            'amount'       => ['label' => 'Amount', 'col' => 'col-md-6', 'attrs' => ['inputmode' => 'decimal', 'maxlength' => 30, 'required' => true], 'help' => 'With a minus to take something back.'],
            'note'         => ['label' => 'Note on the payslip', 'attrs' => ['maxlength' => 150]],
        ], 'Add');
    }

    public function saveExtra(string $id): void
    {
        $this->act('erp.payroll.manage', 'erp.payroll.extra', function (Connection $db) use ($id): array {
            $employee  = $this->pick('employee_id') ?? throw new \DomainException('Choose the employee.');
            $component = $this->pick('component_id') ?? throw new \DomainException('Choose what it is for.');
            $amount    = $this->amount();
            Runs::addExtra($db, $id, $employee, $component, $amount, $this->text('note', 150));

            return ['message' => 'Added, and the payroll calculated again.', 'id' => $id, 'details' => ['employee' => $employee, 'amount' => $amount]];
        });
    }

    public function deleteExtra(string $id, string $extraId): void
    {
        $this->act('erp.payroll.manage', 'erp.payroll.extra-delete', static function (Connection $db) use ($id, $extraId): array {
            Runs::removeExtra($db, $id, $extraId);

            return ['message' => 'Removed, and the payroll calculated again.', 'id' => $id, 'details' => ['extra' => $extraId]];
        });
    }

    /** One row per employee, with a column for each thing on the payslips. */
    public function export(string $id): void
    {
        $this->requirePermission('erp.payroll.view');
        $run    = $this->run($id);
        $slips  = $this->db('erp_pay_slips')->where('run_id', $id)->orderBy('employee_number', 'ASC')->get() ?: [];
        $byslip = $labels = [];
        foreach ($this->db('erp_pay_slip_lines')->select('erp_pay_slip_lines.slip_id, erp_pay_slip_lines.kind, erp_pay_slip_lines.label, erp_pay_slip_lines.amount')->join('erp_pay_slips s', 's.id = erp_pay_slip_lines.slip_id', 'INNER')
            ->where('s.run_id', $id)->orderBy('erp_pay_slip_lines.kind', 'ASC')->orderBy('erp_pay_slip_lines.label', 'ASC')->get() ?: [] as $line) {
            if ($line['kind'] === 'tax') {
                continue; // has a column of its own
            }
            $key = "{$line['kind']} {$line['label']}";
            $labels[$key] = $line['label'];
            $byslip[$line['slip_id']][$key] = Money::add($byslip[$line['slip_id']][$key] ?? '0', $line['amount']);
        }
        $fixed = ['employee_number' => 'Number', 'employee_name' => 'Name', 'job_title' => 'Job title', 'department' => 'Department', 'tax_status' => 'Tax status'];
        $sums  = ['gross' => 'Gross', 'taxable' => 'Taxable', 'social_employee' => 'Social security, employee', 'social_employer' => 'Social security, company', 'tax' => 'Income tax', 'deductions' => 'Deductions', 'net' => 'Net'];
        Auth::audit('erp.payroll.export', $this->module, $id);
        $this->csv('payroll-' . substr($run['period'], 0, 7), [...array_values($fixed), ...array_values($labels), ...array_values($sums)], array_map(static fn(array $slip): array => [
            ...array_map(static fn(string $c): string => $slip[$c], array_keys($fixed)), ...array_map(static fn(string $key): string => $byslip[$slip['id']][$key] ?? '0', array_keys($labels)), ...array_map(static fn(string $c): string => $slip[$c], array_keys($sums)),
        ], $slips));
    }

    /** What to transfer to whom. It shows bank accounts, so it also takes the right to see private data, and is logged. */
    public function transfers(string $id): void
    {
        $this->requirePermission('erp.payroll.pay');
        $this->requirePermission('erp.hr.private');
        $run = $this->run($id);
        if ($run['status'] !== 'posted') {
            $this->flash('error', 'Transfers can be downloaded once the payroll is booked.');
            $this->redirect($this->baseUrl . self::URL . "/runs/{$id}");
        }
        $people = array_column($this->db('erp_employees')->select('erp_employees.*')->join('erp_pay_slips s', 's.employee_id = erp_employees.id', 'INNER')->where('s.run_id', $id)->get() ?: [], null, 'id');
        $rows   = [];
        foreach ($this->db('erp_pay_slips')->where('run_id', $id)->where('net', 0, '>')->orderBy('employee_name', 'ASC')->get() ?: [] as $slip) {
            $private = Employees::openPrivate($people[$slip['employee_id']]);
            $rows[]  = [$slip['employee_name'], $private['bank_name'], $private['bank_holder'] ?: $slip['employee_name'], $private['bank_account'] ?? 'Cannot be read, enter it again', $slip['net'], "{$run['number']} {$slip['employee_number']}"];
        }
        Auth::audit('erp.payroll.transfers', $this->module, $id);
        $this->csv('transfers-' . str_replace('/', '-', $run['number']), ['Employee', 'Bank', 'Account holder', 'Account number', 'Amount', 'Reference'], $rows);
    }

    public function reversal(string $id): void
    {
        $this->requirePermission('erp.payroll.approve');
        $this->askReversal('This takes the payroll back out of the books and opens its days in HR again. Then you can correct them and calculate the month once more.', $this->find('erp_pay_runs', $id)['booked_on'], self::URL . "/runs/{$id}/reverse");
    }

    public function reverse(string $id): void
    {
        $this->act('erp.payroll.approve', 'erp.payroll.reverse', function (Connection $db) use ($id): array {
            $reason = $this->text('reason', 150);
            Runs::reverse($db, $id, $this->text('date'), $reason);

            return ['message' => 'The payroll is reversed.', 'id' => $id, 'details' => ['reason' => $reason]];
        });
    }

    public function payForm(string $id): void
    {
        $this->requirePermission('erp.payroll.pay');
        $run      = $this->find('erp_pay_runs', $id);
        $accounts = $this->db('erp_accounts')->where('category', 'cash')->where('is_active', 1)->orderBy('code', 'ASC')->get() ?: [];
        $this->ask(self::URL . "/runs/{$id}/pay", [
            'date'       => ['label' => 'Paid on', 'type' => 'date', 'value' => max(date('Y-m-d'), $run['booked_on']), 'col' => 'col-md-5', 'attrs' => ['required' => true, 'min' => $run['booked_on']]],
            'account_id' => ['label' => 'From', 'type' => 'select', 'col' => 'col-md-7', 'options' => array_column(array_map(static fn(array $a): array => ['id' => $a['id'], 'label' => "{$a['code']} {$a['name']}"], $accounts), 'label', 'id')],
        ], 'Enter Payment', 'Enter that all salaries of this payroll were paid out, together ' . Money::withSymbol($run['net']) . '. This does not send any money.');
    }

    public function pay(string $id): void
    {
        $this->act('erp.payroll.pay', 'erp.payroll.pay', function (Connection $db) use ($id): array {
            $payment = Runs::pay($db, $id, $this->text('date'), $this->text('account_id'));

            return ['message' => 'The payment is booked.', 'id' => $id, 'details' => ['payment' => $payment]];
        });
    }

    public function paymentReversal(string $id): void
    {
        $this->requirePermission('erp.payroll.pay');
        $this->askReversal('This takes the payment back out of the books. The salaries are unpaid again.', $this->find('erp_pay_payments', $id)['paid_on'], self::URL . "/payments/{$id}/reverse");
    }

    public function reversePayment(string $id): void
    {
        $this->act('erp.payroll.pay', 'erp.payroll.payment-reverse', function (Connection $db) use ($id): array {
            $reason = $this->text('reason', 150);
            $run    = Runs::reversePayment($db, $id, $this->text('date'), $reason);

            return ['message' => 'The payment is reversed.', 'id' => $run, 'details' => ['payment' => $id, 'reason' => $reason]];
        });
    }

    private function run(string $id): array
    {
        return $this->db('erp_pay_runs')->where('id', $id)->get(1) ?: $this->missing();
    }
}
