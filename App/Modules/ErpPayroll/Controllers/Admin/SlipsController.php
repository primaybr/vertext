<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpHr\Employees;
use App\Modules\ErpPayroll\Runs;
use Core\Model;

/** Payslips, for payroll staff and for the employees themselves. */
class SlipsController extends PayrollController
{
    public function show(string $id): void
    {
        $this->requirePermission('erp.payroll.view');
        $slip = $this->slip($id) ?? $this->missing();

        $this->adminRender('modules/erp-payroll/admin/slip', [
            'slip' => $slip, 'title' => Runs::title($slip), 'lines' => $this->lines($id), 'days' => json_decode($slip['days'], true), 'steps' => json_decode($slip['tax_steps'], true),
        ], $slip['employee_name'], 'erp-payroll.dashboard');
    }

    public function print(string $id): void
    {
        $this->requirePermission('erp.payroll.view');
        $this->printSlip($this->slip($id) ?? $this->missing());
    }

    public function mine(): void
    {
        $this->requirePermission('erp.payroll.self');
        $employee = Employees::ofUser(Auth::id());

        $this->adminRender('modules/erp-payroll/admin/mine', [
            'employee' => $employee,
            'slips'    => $employee === null ? [] : ($this->slips()->where('erp_pay_slips.employee_id', $employee['id'])->where('r.status', 'posted')->orderBy('r.period', 'DESC')->orderBy('r.posted_at', 'DESC')->get() ?: []),
        ], 'My Payslips', 'erp-payroll.me');
    }

    public function printMine(string $id): void
    {
        $this->requirePermission('erp.payroll.self');
        $employee = Employees::ofUser(Auth::id());
        $slip     = $employee === null ? null : $this->slip($id);
        if ($slip === null || $slip['employee_id'] !== $employee['id'] || $slip['status'] !== 'posted') {
            $this->missing('/me');
        }
        $this->printSlip($slip);
    }

    private function printSlip(array $slip): void
    {
        $lines   = $this->lines($slip['id']);
        $days    = json_decode($slip['days'], true);
        $company = array_filter($lines, static fn(array $line): bool => !Money::isZero($line['employer_amount']));
        $signed  = static fn(array $line): string => $line['kind'] === 'earning' ? $line['amount'] : Money::sub('0', $line['amount']);

        $this->printDocument([
            'title' => 'Payslip', 'number' => $slip['number'] ?? '', 'mark' => $slip['status'] === 'posted' ? '' : Runs::STATUSES[$slip['status']],
            'party_label' => 'Employee', 'party' => $slip['employee_name'], 'party_address' => implode("\n", array_filter([$slip['employee_number'], $slip['job_title'], $slip['department']])),
            'facts' => ['For' => date('F Y', (int) strtotime($slip['period'])), 'Kind' => $slip['kind'] === 'regular' ? '' : Runs::KINDS['extra'], 'Paid on' => $slip['paid_on'] === null ? '' : date('M j, Y', (int) strtotime($slip['paid_on'])),
                'Days at work' => isset($days['present']) ? Money::plain((string) $days['present']) : '', 'Tax status' => $slip['tax_status']],
            'columns' => ['Description' => false, 'Details' => false, 'Amount' => true],
            'rows' => array_map(static fn(array $line): array => [$line['label'], $line['note'], Money::format($signed($line))], array_values(array_filter($lines, static fn(array $line): bool => !Money::isZero($line['amount'])))),
            'totals' => ['Gross pay' => Money::format($slip['gross']), 'Taken off' => Money::format(Money::sub($slip['net'], $slip['gross'])), 'Net pay' => Money::withSymbol($slip['net'])],
            'note' => $company === [] ? '' : "Paid by the company on top:\n" . implode("\n", array_map(static fn(array $line): string => "{$line['label']}: " . Money::format($line['employer_amount']), $company)),
        ]);
    }

    private function slips(): Model
    {
        return $this->db('erp_pay_slips')->select("erp_pay_slips.*, r.kind, r.period, r.number, r.status, r.booked_on, (SELECT p.paid_on FROM erp_pay_payments p WHERE p.run_id = r.id AND p.status = 'posted') AS paid_on")
            ->join('erp_pay_runs r', 'r.id = erp_pay_slips.run_id', 'INNER');
    }

    private function slip(string $id): ?array
    {
        return $this->slips()->where('erp_pay_slips.id', $id)->get(1) ?: null;
    }

    /** Earnings first, then what is taken off. */
    private function lines(string $id): array
    {
        $lines = $this->db('erp_pay_slip_lines')->where('slip_id', $id)->orderBy('position', 'ASC')->get() ?: [];
        $order = ['earning' => 0, 'social' => 1, 'tax' => 2, 'deduction' => 3];
        usort($lines, static fn(array $a, array $b): int => [$order[$a['kind']], $a['position']] <=> [$order[$b['kind']], $b['position']]);

        return $lines;
    }
}
