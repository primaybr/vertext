<?php use App\Modules\ErpCore\Money; use App\Modules\ErpPayroll\Runs; ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-user me-2 text-primary"></i>My Payslips</h1>
    <p class="vtx-page-desc"><?php echo $employee === null ? 'What you were paid.' : htmlspecialchars("{$employee['name']}, {$employee['number']}"); ?></p>
  </div>
</div>

<?php if ($employee === null): ?>
<div class="vtx-alert vtx-alert-warning">Your user account belongs to no employee. Ask HR to link it.</div>
<?php else: ?>
<div class="vtx-panel">
  <?php if ($slips === []): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-file"></i></div>
    <div class="vtx-empty-title">No payslips yet</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Payroll</th><th>Paid on</th><th class="erp-num">Gross</th><th class="erp-num">Net</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($slips as $row): ?>
        <tr>
          <td class="cell-primary"><?php echo Runs::title($row); ?></td>
          <td class="cell-muted erp-nowrap"><?php echo $row['paid_on'] === null ? 'Not yet' : date('M j, Y', (int) strtotime($row['paid_on'])); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['gross'])); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['net'])); ?></td>
          <td><div class="cell-actions"><a class="btn btn-sm btn-outline-secondary" href="{{baseUrl}}/admin/erp/payroll/me/<?php echo htmlspecialchars($row['id']); ?>" target="_blank" rel="noopener">Open Payslip</a></div></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>
