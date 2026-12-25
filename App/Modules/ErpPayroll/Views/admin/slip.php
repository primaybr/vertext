<?php
use App\Modules\ErpCore\Money;
use App\Modules\ErpPayroll\Runs;
use App\Modules\ErpPayroll\WageTax;
$amount = static fn(string $value): string => htmlspecialchars(Money::format($value));
$off    = static fn(string $value): string => Money::sub('0', $value);
$facts  = array_filter([
    'Job title' => $slip['job_title'], 'Department' => $slip['department'], 'Income tax' => trim("{$slip['tax_status']}, " . WageTax::TREATMENTS[$slip['treatment']], ', '),
    'Working days this month' => isset($days['month']) ? "{$days['paid']} of {$days['month']} under contract" : '',
    'Days counted' => !isset($days['month']) ? '' : Money::plain((string) $days['present']) . ' at work, ' . Money::plain((string) $days['paid_leave']) . ' paid leave, ' . Money::plain((string) $days['unpaid']) . ' unpaid',
]);
$steps  = $steps['method'] === 'none' ? [] : ($steps['method'] === 'monthly'
    ? ['Taxable income this month' => $steps['income'], 'Tax on it' => $steps['tax'], 'Withheld earlier this month' => $off($steps['withheld'])]
    : ['Taxable income this year' => $steps['gross'], 'Job expenses' => $off($steps['expense']), 'Contributions' => $off($steps['contributions']), 'Net income' => $steps['net'], 'Net income from before' => $steps['prior_net'],
        'Net income of the year' => $steps['total'], 'Tax-free income' => $off($steps['allowance']), 'Taxed, rounded down' => $steps['taxable'], 'Tax for the year' => $steps['tax'], 'Withheld from income before' => $off($steps['prior_tax']), 'Withheld earlier this year' => $off($steps['withheld'])]);
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-file me-2 text-primary"></i><?php echo htmlspecialchars($slip['employee_name']); ?></h1>
    <p class="vtx-page-desc"><?php echo htmlspecialchars("{$slip['employee_number']}, {$title}"); ?><?php if ($slip['status'] !== 'posted'): ?> <span class="vtx-tag warning"><?php echo Runs::STATUSES[$slip['status']]; ?></span><?php endif; ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/payroll/runs/<?php echo htmlspecialchars($slip['run_id']); ?>">Open Payroll</a>
    <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/payroll/employees/<?php echo htmlspecialchars($slip['employee_id']); ?>">Pay Data</a>
    <a class="btn btn-primary" href="{{baseUrl}}/admin/erp/payroll/slips/<?php echo htmlspecialchars($slip['id']); ?>/print" target="_blank" rel="noopener"><i class="pi pi-print me-1"></i> Print</a>
  </div>
</div>

<div class="vtx-panel mb-3">
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Description</th><th>Details</th><th class="erp-num">Employee</th><th class="erp-num">Company pays on top</th></tr></thead>
      <tbody>
        <?php foreach ($lines as $line): ?>
        <tr>
          <td class="cell-primary"><?php echo htmlspecialchars($line['label']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($line['note']); ?></td>
          <td class="erp-num"><?php echo $amount($line['kind'] === 'earning' ? $line['amount'] : $off($line['amount'])); ?></td>
          <td class="erp-num"><?php echo Money::isZero($line['employer_amount']) ? '' : $amount($line['employer_amount']); ?></td>
        </tr>
        <?php endforeach; ?>
        <tr class="erp-total"><td colspan="2">Net pay</td><td class="erp-num"><?php echo $amount($slip['net']); ?></td><td class="erp-num"><?php echo $amount($slip['social_employer']); ?></td></tr>
      </tbody>
    </table>
  </div>
</div>

<div class="vtx-panel mb-3">
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <tbody>
        <?php foreach ($facts as $label => $value): ?><tr><td class="cell-muted erp-nowrap"><?php echo $label; ?></td><td><?php echo htmlspecialchars($value); ?></td></tr><?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($steps !== []): ?>
<div class="vtx-panel">
  <div class="vtx-panel-head"><h2 class="vtx-panel-title">How the income tax was worked out</h2></div>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <tbody>
        <?php foreach ($steps as $label => $value): ?><tr><td><?php echo $label; ?></td><td class="erp-num"><?php echo $amount($value); ?></td></tr><?php endforeach; ?>
        <tr class="erp-total"><td><?php echo str_starts_with($slip['tax'], '-') ? 'Paid back now' : 'Withheld now'; ?></td><td class="erp-num"><?php echo $amount(ltrim($slip['tax'], '-')); ?></td></tr>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
