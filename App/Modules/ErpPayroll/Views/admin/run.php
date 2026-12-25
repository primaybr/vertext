<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpPayroll\Runs;
$url       = "{$baseUrl}/admin/erp/payroll/runs/{$run['id']}";
$slipUrl   = "{$baseUrl}/admin/erp/payroll/slips";
$core      = dirname(__DIR__, 2) . '/erp-core/admin';
$day       = static fn(string $date): string => date('M j, Y', (int) strtotime($date));
$canManage = Auth::can('erp.payroll.manage');
$canPay    = Auth::can('erp.payroll.pay');
$isDraft   = $run['status'] === 'draft';
$isPosted  = $run['status'] === 'posted';
$tags      = ['draft' => 'warning', 'pending' => 'info', 'posted' => 'success', 'reversed' => ''];
$columns   = ['gross' => 'Gross', 'social_employee' => 'Social security', 'tax' => 'Income tax', 'deductions' => 'Deductions', 'net' => 'Net', 'social_employer' => 'Company pays on top'];
?>
<div id="erp-payroll-run" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-briefcase me-2 text-primary"></i><?php echo htmlspecialchars($title); ?></h1>
      <p class="vtx-page-desc"><?php if ($run['number'] !== null): ?><span class="me-2"><?php echo htmlspecialchars($run['number']); ?></span><?php endif; ?><span class="vtx-tag <?php echo $tags[$run['status']]; ?>"><?php echo Runs::STATUSES[$run['status']]; ?></span><?php if ($payment !== null): ?> <span class="vtx-tag success">Paid</span><?php endif; ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/payroll">All Payrolls</a>
      <?php if ($slips !== []): ?><a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($url); ?>/export"><i class="pi pi-download me-1"></i> CSV</a><?php endif; ?>
      <?php if ($journalUrl !== null): ?><a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($journalUrl); ?>">Open Journal</a><?php endif; ?>
      <?php if ($isDraft && $canManage): ?>
      <?php $stepUrl = "{$url}/delete"; $step = ['run-delete', 'Delete', 'pi-trash', 'btn-outline-secondary', 'Delete draft', 'Delete this draft with everything added to it? This cannot be undone.']; require "{$core}/_step.php"; ?>
      <form method="POST" action="<?php echo htmlspecialchars($url); ?>/refresh" data-ajax-form data-ajax-panel="erp-payroll-run">
        <input type="hidden" name="csrf_token" value="{{csrf_token}}">
        <button type="submit" class="btn btn-outline-secondary"><i class="pi pi-refresh me-1"></i> Recalculate</button>
      </form>
      <?php $stepUrl = "{$url}/submit"; $step = ['run-submit', 'Submit', 'pi-send', 'btn-primary', 'Submit for approval', 'Submit this payroll? It is booked as soon as somebody approves it.']; require "{$core}/_step.php"; ?>
      <?php endif; ?>
      <?php if ($run['status'] === 'pending'): ?>
      <?php if ($canManage) { $stepUrl = "{$url}/withdraw"; $step = ['run-withdraw', 'Withdraw', 'pi-history', 'btn-outline-secondary', 'Withdraw', 'Take this back to change it?']; require "{$core}/_step.php"; } ?>
      <?php if (Auth::can('erp.payroll.approve')): ?><a class="btn btn-primary" href="{{baseUrl}}/admin/erp/approvals">Open Approvals</a><?php endif; ?>
      <?php endif; ?>
      <?php if ($isPosted): ?>
      <?php if ($payment === null && Auth::can('erp.payroll.approve')): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/reverse" data-form-title="Reverse Payroll" data-form-size="modal-md"><i class="pi pi-history me-1"></i> Reverse</button><?php endif; ?>
      <?php if ($canPay && Auth::can('erp.hr.private')): ?><a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($url); ?>/transfers"><i class="pi pi-download me-1"></i> Bank Transfers</a><?php endif; ?>
      <?php if ($canPay && $payment === null && !Money::isZero($run['net'])): ?><button type="button" class="btn btn-primary" data-form-url="<?php echo htmlspecialchars($url); ?>/pay" data-form-title="Enter Payment" data-form-size="modal-lg"><i class="pi pi-check me-1"></i> Enter Payment</button><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <?php $document = $run; require "{$core}/_reversed.php"; ?>

  <?php if ($issues !== [] && in_array($run['status'], ['draft', 'pending'], true)): ?>
  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Check this first</h2></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <tbody>
          <?php foreach ($issues as $issue): ?>
          <tr>
            <td class="erp-nowrap"><span class="vtx-tag <?php echo $issue['stop'] ? 'error' : 'warning'; ?>"><?php echo $issue['stop'] ? 'Has to be fixed' : 'Note'; ?></span></td>
            <td><?php if ($issue['employee_id'] !== null): ?><a href="{{baseUrl}}/admin/erp/payroll/employees/<?php echo htmlspecialchars($issue['employee_id']); ?>"><?php echo htmlspecialchars($issue['name']); ?></a>: <?php endif; ?><?php echo htmlspecialchars($issue['text']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head">
      <h2 class="vtx-panel-title">Payslips</h2>
      <span class="cell-muted">Booked on <?php echo $day($run['booked_on']); ?><?php echo $run['days_from'] === null ? '' : ', days counted from ' . $day($run['days_from']) . ' to ' . $day($run['days_to']); ?></span>
    </div>
    <?php if ($slips === []): ?>
    <div class="vtx-panel-body cell-muted"><?php echo $run['kind'] === 'extra' ? 'Add what is to be paid below.' : 'Nobody is paid yet.'; ?></div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Employee</th><?php foreach ($columns as $label): ?><th class="erp-num"><?php echo $label; ?></th><?php endforeach; ?></tr></thead>
        <tbody>
          <?php foreach ($slips as $row): ?>
          <tr>
            <td class="cell-primary"><a href="<?php echo htmlspecialchars("{$slipUrl}/{$row['id']}"); ?>"><?php echo htmlspecialchars($row['employee_name']); ?></a><div class="cell-muted"><?php echo htmlspecialchars(implode(', ', array_filter([$row['employee_number'], $row['department'], $row['tax_status']]))); ?></div></td>
            <?php foreach (array_keys($columns) as $column): ?><td class="erp-num"><?php echo htmlspecialchars(Money::format($row[$column])); ?></td><?php endforeach; ?>
          </tr>
          <?php endforeach; ?>
          <tr class="erp-total"><td><?php echo count($slips) . (count($slips) === 1 ? ' employee' : ' employees'); ?></td><?php foreach (array_keys($columns) as $column): ?><td class="erp-num"><?php echo htmlspecialchars(Money::format($run[$column])); ?></td><?php endforeach; ?></tr>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
    <?php if ($run['note'] !== ''): ?><div class="vtx-panel-body cell-muted"><?php echo htmlspecialchars($run['note']); ?></div><?php endif; ?>
  </div>

  <?php if ($extras !== [] || ($isDraft && $canManage)): ?>
  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head">
      <h2 class="vtx-panel-title">Added to this payroll</h2>
      <?php if ($isDraft && $canManage): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/extra" data-form-title="Add to Payroll" data-form-size="modal-lg"><i class="pi pi-plus me-1"></i> Add</button><?php endif; ?>
    </div>
    <?php if ($extras === []): ?>
    <div class="vtx-panel-body cell-muted">Overtime, a bonus, or a correction for one employee.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Employee</th><th>For</th><th>Note</th><th class="erp-num">Amount</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($extras as $row): ?>
          <tr>
            <td class="cell-primary"><?php echo htmlspecialchars($row['employee']); ?></td>
            <td><?php echo htmlspecialchars($row['component']) . ($row['kind'] === 'deduction' ? ' <span class="cell-muted">(deduction)</span>' : ''); ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($row['note']); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['amount'])); ?></td>
            <td><?php if ($isDraft && $canManage): ?><div class="cell-actions"><?php $drop = ["extra-{$row['id']}", "{$url}/extra/{$row['id']}/delete", 'Remove', "Remove \"{$row['component']}\" of {$row['employee']} from this payroll?"]; require dirname(__DIR__, 2) . '/erp-hr/admin/_drop.php'; ?></div><?php endif; ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($payments !== []): ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Payment</h2></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Paid on</th><th>From</th><th class="erp-num">Amount</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($payments as $row): ?>
          <tr>
            <td class="erp-nowrap"><?php echo $day($row['paid_on']); ?></td>
            <td><?php echo htmlspecialchars("{$row['code']} {$row['account']}"); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['amount'])); ?></td>
            <td><?php if ($row['status'] === 'posted'): ?><span class="vtx-tag success">Booked</span><?php else: ?><span class="vtx-tag">Reversed</span> <span class="cell-muted"><?php echo htmlspecialchars($row['reversal_reason']); ?></span><?php endif; ?></td>
            <td><?php if ($canPay && $row['status'] === 'posted'): ?><div class="cell-actions"><button type="button" class="vtx-icon-btn" title="Reverse payment" data-form-url="{{baseUrl}}/admin/erp/payroll/payments/<?php echo htmlspecialchars($row['id']); ?>/reverse" data-form-title="Reverse Payment" data-form-size="modal-md"><i class="pi pi-history"></i></button></div><?php endif; ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>
