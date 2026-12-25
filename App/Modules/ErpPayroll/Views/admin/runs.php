<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpPayroll\Runs;
$tags      = ['draft' => 'warning', 'pending' => 'info', 'posted' => 'success', 'reversed' => ''];
$canManage = Auth::can('erp.payroll.manage');
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-briefcase me-2 text-primary"></i>Payrolls</h1>
    <p class="vtx-page-desc">One payroll per month, and extra payments in between. Approving a payroll books it.</p>
  </div>
  <?php if ($canManage && !$isOpen): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/payroll/form" data-form-title="New Payroll" data-form-size="modal-lg"><i class="pi pi-plus me-1"></i> New Payroll</button>
  <?php endif; ?>
</div>
<?php if (!$isReady): ?>
<div class="vtx-alert vtx-alert-warning mb-3">There is no tax table yet, so no income tax would be withheld.<?php if (Auth::can('erp.payroll.settings')): ?> <a href="{{baseUrl}}/admin/erp/payroll/setup">Open Payroll Setup</a><?php endif; ?></div>
<?php endif; ?>

<div class="vtx-panel" id="erp-payroll-runs" data-ajax-refreshable>
  <?php if ($runs === []): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-briefcase"></i></div>
    <div class="vtx-empty-title">No payrolls yet</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Payroll</th><th>Number</th><th>Booked on</th><th class="erp-num">Employees</th><th class="erp-num">Gross</th><th class="erp-num">Net</th><th>Status</th><th>Paid on</th></tr></thead>
      <tbody>
        <?php foreach ($runs as $row): ?>
        <tr>
          <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/payroll/runs/<?php echo htmlspecialchars($row['id']); ?>"><?php echo Runs::title($row); ?></a>
            <?php if ($row['note'] !== ''): ?><div class="cell-muted"><?php echo htmlspecialchars($row['note']); ?></div><?php endif; ?></td>
          <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($row['number'] ?? ''); ?></td>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($row['booked_on'])); ?></td>
          <td class="erp-num"><?php echo (int) $row['people']; ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['gross'])); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['net'])); ?></td>
          <td><span class="vtx-tag <?php echo $tags[$row['status']]; ?>"><?php echo Runs::STATUSES[$row['status']]; ?></span></td>
          <td class="cell-muted erp-nowrap"><?php echo $row['paid_on'] === null ? '' : date('M j, Y', (int) strtotime($row['paid_on'])); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'payrolls'; $query = []; require dirname(__DIR__, 2) . '/erp-core/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
