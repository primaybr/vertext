<?php use App\Modules\ErpCore\Money; use App\Modules\ErpHr\Contracts; use App\Modules\ErpPayroll\WageTax; ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-users me-2 text-primary"></i>Pay Data</h1>
    <p class="vtx-page-desc">Tax status, allowances, regular deductions, and social security of each employee. Salaries are in the contracts under HR.</p>
  </div>
</div>

<?php $path = '/admin/erp/payroll/employees'; $panel = 'erp-payroll-employees'; $placeholder = 'Name, number, job title, or department'; $keep = []; require dirname(__DIR__, 2) . '/erp-core/admin/_search.php'; ?>

<div class="vtx-panel" id="erp-payroll-employees" data-ajax-refreshable>
  <?php if ($employees === []): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-users"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' ? 'No employees yet' : 'Nobody found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Number</th><th>Name</th><th>Department</th><th class="erp-num">Salary</th><th>Tax status</th><th class="erp-num">Components</th></tr></thead>
      <tbody>
        <?php foreach ($employees as $row): $treatment = $row['treatment'] ?: (WageTax::BY_CONTRACT[$row['type'] ?? ''] ?? 'employee'); ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($row['number']); ?></td>
          <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/payroll/employees/<?php echo htmlspecialchars($row['id']); ?>"><?php echo htmlspecialchars($row['name']); ?></a><?php if ($row['job_title'] !== ''): ?><div class="cell-muted"><?php echo htmlspecialchars($row['job_title']); ?></div><?php endif; ?></td>
          <td><?php echo htmlspecialchars($row['department'] ?? ''); ?></td>
          <td class="erp-num"><?php echo $row['salary'] === null ? '<span class="vtx-tag warning">' . ($row['type'] === null ? 'No contract' : 'Missing') . '</span>' : htmlspecialchars(Money::format($row['salary'])) . ' ' . Contracts::PER[$row['salary_per']]; ?></td>
          <td><?php if (($row['tax_status'] ?? '') !== ''): ?><?php echo htmlspecialchars($row['tax_status']); ?><?php elseif (in_array($treatment, ['participant', 'none'], true)): ?><span class="cell-muted">Not needed</span><?php else: ?><span class="vtx-tag warning">Missing</span><?php endif; ?></td>
          <td class="erp-num"><?php echo (int) $row['components']; ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'employees'; $query = ['search' => $search]; require dirname(__DIR__, 2) . '/erp-core/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
