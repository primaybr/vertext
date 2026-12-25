<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Booking;
use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpCore\Approvals;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Tx;
use App\Modules\ErpHr\Employees;
use Core\Database\Connection;
use Core\Model;

/** Payrolls: from draft over approval to booked, paid and, if need be, reversed. */
final class Runs
{
    public const SEQUENCE = 'payroll';
    public const APPROVAL = 'payroll';
    public const KINDS    = ['regular' => 'Monthly payroll', 'extra' => 'Extra payment'];
    public const STATUSES = ['draft' => 'Draft', 'pending' => 'Waiting for approval', 'posted' => 'Booked', 'reversed' => 'Reversed'];

    private const TOTALS = ['gross', 'tax', 'social_employee', 'social_employer', 'deductions', 'net'];

    /**
     * What the next monthly payroll would cover.
     *
     * @return array{period: string, booked_on: string, days_from: string, days_to: string, follows: bool} "follows" when the first day is fixed by the payroll before
     */
    public static function suggest(Connection $db): array
    {
        $last   = self::lastRegular($db);
        $period = $last ? (new \DateTimeImmutable($last['period']))->modify('+1 month') : new \DateTimeImmutable(date('Y-m-01'));

        return [
            'period' => $period->format('Y-m'), 'booked_on' => $period->format('Y-m-t'), 'days_from' => $last ? self::dayAfter($last['days_to']) : $period->format('Y-m-d'),
            'days_to' => min($period->format('Y-m-t'), date('Y-m-d', strtotime('yesterday'))), 'follows' => $last !== null,
        ];
    }

    /**
     * Start a payroll. There is one draft at a time, and months follow each other.
     *
     * @param  array{kind: string, period: string, booked_on: string, days_from: string, days_to: string, note: string} $data Period as YYYY-MM; the days only matter for a monthly payroll
     * @throws \DomainException The message is meant for the user
     */
    public static function create(Connection $db, array $data): string
    {
        self::oneAtATime($db);
        if (!isset(self::KINDS[$data['kind']])) {
            throw new \DomainException('Choose the kind of payroll.');
        }
        $period = Period::checkDate($data['period'] . '-01');
        $first  = $period->format('Y-m-d');
        $end    = $period->format('Y-m-t');
        if ($first > date('Y-m-d')) {
            throw new \DomainException('This month has not started yet.');
        }
        if (Model::on($db, 'erp_pay_runs')->select('id')->whereIn(['status' => ['draft', 'pending']])->get(1)) {
            throw new \DomainException('Another payroll is not finished yet. Book or delete it first.');
        }
        Period::assertOpen($db, $data['booked_on']);
        if ($data['booked_on'] < $first || $data['booked_on'] > $end) {
            throw new \DomainException('The booking date has to be in the month of the payroll.');
        }
        $last = self::last($db);
        if ($last && $last['period'] > $first) {
            throw new \DomainException('A later month is already booked. Add an extra payment there, or reverse it first.');
        }

        $days = ['days_from' => null, 'days_to' => null];
        if ($data['kind'] === 'regular') {
            $previous = self::lastRegular($db);
            if ($previous && $previous['period'] === $first) {
                throw new \DomainException('This month is already booked. Add an extra payment instead.');
            }
            $days = ['days_from' => $previous ? self::dayAfter($previous['days_to']) : $data['days_from'], 'days_to' => $data['days_to']];
            Period::checkDate($days['days_from']);
            Period::checkDate($days['days_to']);
            if ($days['days_from'] > $first && !$previous || $days['days_from'] < $period->modify('-1 month')->format('Y-m-d') && !$previous) {
                throw new \DomainException('Count days from the first of the month, or from a day in the month before.');
            }
            if ($days['days_to'] >= date('Y-m-d')) {
                throw new \DomainException('Count only days that are over, up to yesterday.');
            }
            if ($days['days_to'] < $days['days_from'] || $days['days_to'] > $end) {
                throw new \DomainException("Count days up to one between {$days['days_from']} and {$end}.");
            }
        }
        $id = (string) Model::on($db, 'erp_pay_runs')->save($days + ['kind' => $data['kind'], 'period' => $first, 'booked_on' => $data['booked_on'], 'note' => $data['note'], 'status' => 'draft']);
        self::refresh($db, $id);

        return $id;
    }

    /** Calculate a draft again. */
    public static function refresh(Connection $db, string $id): void
    {
        self::oneAtATime($db);
        $run   = self::get($db, $id, 'draft');
        $built = Payslips::build($db, $run);
        $names = array_column(Model::on($db, 'erp_departments')->select('id, name')->get() ?: [], 'name', 'id');
        Model::on($db, 'erp_pay_slips')->where('run_id', $id)->delete();
        foreach ($built['slips'] as $slip) {
            $row = ['run_id' => $id, 'department' => $names[$slip['department_id'] ?? ''] ?? '', 'days' => json_encode($slip['days']), 'tax_steps' => json_encode($slip['tax_steps'])] + $slip;
            unset($row['lines'], $row['department_id']);
            $slipId = (string) Model::on($db, 'erp_pay_slips')->save($row);
            foreach ($slip['lines'] as $position => $line) {
                Model::on($db, 'erp_pay_slip_lines')->save($line + ['slip_id' => $slipId, 'position' => $position + 1]);
            }
        }
        $totals = [];
        foreach (self::TOTALS as $column) {
            $totals[$column] = Money::add(...array_column($built['slips'], $column));
        }
        Model::on($db, 'erp_pay_runs')->where('id', $id)->update($totals + ['issues' => json_encode($built['issues']), 'checksum' => self::checksum($built)]);
    }

    /**
     * Add something to a draft for one employee, such as a bonus.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function addExtra(Connection $db, string $id, string $employeeId, string $componentId, string $amount, string $note): void
    {
        self::oneAtATime($db);
        $run      = self::get($db, $id, 'draft');
        $employee = Employees::lock($db, $employeeId);
        $end      = (new \DateTimeImmutable($run['period']))->format('Y-m-t');
        $first    = $run['kind'] === 'regular' ? min($run['period'], $run['days_from']) : $run['period'];
        if ($employee['joined_on'] > $end || ($employee['left_on'] !== null && $employee['left_on'] < $first)) {
            throw new \DomainException("\"{$employee['name']}\" does not work here in this time.");
        }
        $component = Model::on($db, 'erp_pay_components')->where('id', $componentId)->whereNull('deleted_at')->get(1);
        if (!$component || $component['basis'] !== 'once') {
            throw new \DomainException('Choose what it is for.');
        }
        if (Money::isZero(Money::toCurrency($amount))) {
            throw new \DomainException('Enter an amount.');
        }
        Model::on($db, 'erp_pay_extras')->save(['run_id' => $id, 'employee_id' => $employeeId, 'component_id' => $componentId, 'amount' => Money::toCurrency($amount), 'note' => $note]);
        self::refresh($db, $id);
    }

    public static function removeExtra(Connection $db, string $id, string $extraId): void
    {
        self::oneAtATime($db);
        self::get($db, $id, 'draft');
        Model::on($db, 'erp_pay_extras')->where('id', $extraId)->where('run_id', $id)->delete();
        self::refresh($db, $id);
    }

    /** Ask for approval. Nothing can change until then, except by withdrawing it. */
    public static function submit(Connection $db, string $id, ?string $userId): void
    {
        self::oneAtATime($db);
        $run = self::get($db, $id, 'draft');
        self::assertCurrent($db, $run);
        $people = (int) Model::on($db, 'erp_pay_slips')->where('run_id', $id)->totalRows();
        if ($people === 0) {
            throw new \DomainException('There is nobody to pay.');
        }
        foreach (['salaries', 'social_costs', 'net_pay', 'wage_tax', 'social_payable'] as $role) {
            Accounts::forRole($db, $role); // better now than after the approval
        }
        Tx::advance($db, 'erp_pay_runs', $id, 'draft', 'pending');
        Approvals::request($db, self::APPROVAL, [
            'document_id' => $id, 'title' => self::title($run) . ", {$people} " . ($people === 1 ? 'employee' : 'employees'), 'url' => "/admin/erp/payroll/runs/{$id}", 'amount' => $run['net'],
        ], $userId);
    }

    public static function withdraw(Connection $db, string $id): void
    {
        self::oneAtATime($db);
        Approvals::withdraw($db, self::APPROVAL, $id);
        Tx::advance($db, 'erp_pay_runs', $id, 'pending', 'draft');
    }

    /** Called by Approvals within the transaction of the decision. Approving books the payroll. */
    public static function approvalDecided(Connection $db, array $approval, bool $approved): void
    {
        self::oneAtATime($db);
        $id = $approval['document_id'];
        if (!$approved) {
            Tx::advance($db, 'erp_pay_runs', $id, 'pending', 'draft');
            return;
        }
        $run   = self::get($db, $id, 'pending');
        $slips = Model::on($db, 'erp_pay_slips')->select('id, employee_id')->where('run_id', $id)->orderBy('employee_id', 'ASC')->get() ?: [];
        foreach ($slips as $slip) {
            Employees::lock($db, $slip['employee_id']); // attendance, leave and contracts wait from here on
        }
        self::assertCurrent($db, $run);

        $number  = Sequence::next($db, self::SEQUENCE, $run['booked_on']);
        $journal = Booking::post($db, [
            'date' => $run['booked_on'], 'description' => self::title($run), 'reference' => $number, 'source_type' => self::SEQUENCE, 'source_id' => $id, 'source_url' => "/admin/erp/payroll/runs/{$id}",
        ], self::amounts($db, $run));
        Tx::advance($db, 'erp_pay_runs', $id, 'pending', 'posted', ['number' => $number, 'journal_id' => $journal, 'posted_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.u')]);
        if ($run['kind'] === 'regular') {
            foreach ($slips as $slip) {
                Employees::close($db, $slip['employee_id'], (new \DateTimeImmutable($run['period']))->format('Y-m-t'), $run['days_to']);
            }
        }
    }

    public static function delete(Connection $db, string $id): void
    {
        self::oneAtATime($db);
        self::get($db, $id, 'draft');
        Model::on($db, 'erp_pay_runs')->where('id', $id)->delete();
    }

    /** Take the last payroll back out of the books and open its days again. */
    public static function reverse(Connection $db, string $id, string $date, string $reason): void
    {
        self::oneAtATime($db);
        $run = self::get($db, $id, 'posted');
        Booking::checkReversal($run['booked_on'], $date, $reason);
        if (self::last($db)['id'] !== $id) {
            throw new \DomainException('Later payrolls build on this one. Reverse the last one first.');
        }
        if (Model::on($db, 'erp_pay_runs')->select('id')->whereIn(['status' => ['draft', 'pending']])->get(1)) {
            throw new \DomainException('Another payroll is not finished yet. Delete it first.');
        }
        if (self::payment($db, $id)) {
            throw new \DomainException('This payroll is paid. Reverse the payment first.');
        }
        if ($run['journal_id'] !== null) {
            Ledger::reverse($db, $run['journal_id'], $date, $reason);
        }
        Tx::advance($db, 'erp_pay_runs', $id, 'posted', 'reversed', ['reversed_on' => $date, 'reversal_reason' => $reason]);
        if ($run['kind'] !== 'regular') {
            return;
        }
        foreach (Model::on($db, 'erp_pay_slips')->select('employee_id')->where('run_id', $id)->orderBy('employee_id', 'ASC')->get() ?: [] as $slip) {
            $before = Model::on($db, 'erp_pay_runs')->select('erp_pay_runs.period, erp_pay_runs.days_to')->join('erp_pay_slips s', 's.run_id = erp_pay_runs.id', 'INNER')
                ->where('s.employee_id', $slip['employee_id'])->where('erp_pay_runs.status', 'posted')->where('erp_pay_runs.kind', 'regular')->orderBy('erp_pay_runs.period', 'DESC')->get(1);
            Employees::close($db, $slip['employee_id'], $before ? (new \DateTimeImmutable($before['period']))->format('Y-m-t') : null, $before['days_to'] ?? null);
        }
    }

    /** Enter that the salaries were paid out, all at once. */
    public static function pay(Connection $db, string $id, string $date, string $accountId): string
    {
        self::oneAtATime($db);
        $run = self::get($db, $id, 'posted');
        Period::assertOpen($db, $date);
        if ($date < $run['booked_on']) {
            throw new \DomainException("The payment cannot be dated before the payroll, which is booked on {$run['booked_on']}.");
        }
        if (self::payment($db, $id)) {
            throw new \DomainException('This payroll is already paid.');
        }
        if (Money::isZero($run['net'])) {
            throw new \DomainException('There is nothing to pay out.');
        }
        $account = preg_match('/^[a-f0-9\-]{36}$/D', $accountId) === 1 ? Model::on($db, 'erp_accounts')->where('id', $accountId)->where('category', 'cash')->where('is_active', 1)->get(1) : null;
        if (!$account) {
            throw new \DomainException('Choose the cash or bank account.');
        }
        $payment = (string) Model::on($db, 'erp_pay_payments')->save(['run_id' => $id, 'paid_on' => $date, 'account_id' => $accountId, 'amount' => $run['net'], 'status' => 'posted']);
        // To the account the payroll was booked on, also if another one is chosen for this by now
        $line    = Model::on($db, 'erp_journal_lines')->where('journal_id', $run['journal_id'])->where('description', self::NET_LINE)->get(1);
        $journal = Booking::post($db, [
            'date' => $date, 'description' => 'Salaries paid: ' . self::title($run), 'reference' => $run['number'], 'source_type' => 'payroll-payment', 'source_id' => $payment, 'source_url' => "/admin/erp/payroll/runs/{$id}",
        ], [[$line['account_id'], $run['net']], [$accountId, Money::sub('0', $run['net'])]]);
        Model::on($db, 'erp_pay_payments')->where('id', $payment)->update(['journal_id' => $journal]);

        return $payment;
    }

    /** @return string Id of the payroll, which is unpaid again */
    public static function reversePayment(Connection $db, string $paymentId, string $date, string $reason): string
    {
        self::oneAtATime($db);
        $payment = Model::on($db, 'erp_pay_payments')->where('id', $paymentId)->get(1) ?: throw new \DomainException('This payment no longer exists.');
        Booking::checkReversal($payment['paid_on'], $date, $reason);
        Tx::advance($db, 'erp_pay_payments', $paymentId, 'posted', 'reversed', ['reversed_on' => $date, 'reversal_reason' => $reason]);
        Ledger::reverse($db, $payment['journal_id'], $date, $reason);

        return $payment['run_id'];
    }

    /** The payment that stands for a payroll, or null. */
    public static function payment(Connection $db, string $id): ?array
    {
        return Model::on($db, 'erp_pay_payments')->where('run_id', $id)->where('status', 'posted')->get(1) ?: null;
    }

    /** "Monthly payroll June 2026" */
    public static function title(array $run): string
    {
        return self::KINDS[$run['kind']] . ' ' . (new \DateTimeImmutable($run['period']))->format('F Y');
    }

    private const NET_LINE = 'Net pay';

    /** The journal of a payroll: one line per account. @return list<array{0: string, 1: string, 2: array}> */
    private static function amounts(Connection $db, array $run): array
    {
        $db->query("SELECT kind, account_id, SUM(amount) AS amount, SUM(employer_amount) AS employer_amount FROM erp_pay_slip_lines
                    WHERE slip_id IN (SELECT id FROM erp_pay_slips WHERE run_id = :id) GROUP BY kind, account_id ORDER BY kind, account_id NULLS FIRST");
        $db->arrayBind([':id' => $run['id']]);
        $amounts = [];
        foreach ($db->resultSet() ?: [] as $row) {
            $amount = Money::add((string) $row['amount']);
            $minus  = Money::sub('0', $amount);
            $amounts = [...$amounts, ...match ($row['kind']) {
                'earning'   => [[$row['account_id'] ?? Accounts::forRole($db, 'salaries'), $amount, ['description' => 'Salaries']]],
                'deduction' => [[$row['account_id'], $minus, ['description' => 'Deductions']]],
                'tax'       => [[Accounts::forRole($db, 'wage_tax'), $minus, ['description' => 'Income tax']]],
                'social'    => [
                    [Accounts::forRole($db, 'social_costs'), (string) $row['employer_amount'], ['description' => 'Social security, company']],
                    [Accounts::forRole($db, 'social_payable'), Money::sub($minus, (string) $row['employer_amount']), ['description' => 'Social security']],
                ],
            }];
        }

        return [...$amounts, [Accounts::forRole($db, 'net_pay'), Money::sub('0', $run['net']), ['description' => self::NET_LINE]]];
    }

    /** @throws \DomainException When the payslips are not what would come out now */
    private static function assertCurrent(Connection $db, array $run): void
    {
        $built = Payslips::build($db, $run);
        if (self::checksum($built) !== $run['checksum']) {
            throw new \DomainException($run['status'] === 'draft' ? 'Salaries, attendance or settings have changed since. Press Recalculate and check the payroll again.'
                : 'Salaries, attendance or settings have changed since this was submitted. Reject it, so that it can be calculated again.');
        }
        foreach ($built['issues'] as $issue) {
            if ($issue['stop']) {
                throw new \DomainException(trim("{$issue['name']}: {$issue['text']}", ': '));
            }
        }
    }

    private static function checksum(array $built): string
    {
        return sha1(json_encode($built['slips'], JSON_THROW_ON_ERROR));
    }

    private static function get(Connection $db, string $id, string $status): array
    {
        $run = Model::on($db, 'erp_pay_runs')->where('id', $id)->get(1) ?: throw new \DomainException('This payroll no longer exists.');
        if ($run['status'] !== $status) {
            throw new \DomainException('Someone else has changed this in the meantime. Reload the page and try again.');
        }

        return $run;
    }

    private static function last(Connection $db): ?array
    {
        return Model::on($db, 'erp_pay_runs')->where('status', 'posted')->orderBy('period', 'DESC')->orderBy('posted_at', 'DESC')->get(1) ?: null;
    }

    private static function lastRegular(Connection $db): ?array
    {
        return Model::on($db, 'erp_pay_runs')->where('status', 'posted')->where('kind', 'regular')->orderBy('period', 'DESC')->get(1) ?: null;
    }

    private static function dayAfter(string $date): string
    {
        return (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
    }

    /** Payrolls are rare and build on each other, so whoever changes one waits for the others. */
    private static function oneAtATime(Connection $db): void
    {
        Tx::require($db);
        $db->query("SELECT pg_advisory_xact_lock(hashtext('erp_pay_runs'))");
        $db->execute();
    }
}
