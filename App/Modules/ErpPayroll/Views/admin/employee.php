<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpHr\Contracts;
use App\Modules\ErpPayroll\PaySetup;
use App\Modules\ErpPayroll\Runs;
use App\Modules\ErpPayroll\WageTax;
$url       = "{$baseUrl}/admin/erp/payroll/employees/{$employee['id']}";
$canManage = Auth::can('erp.payroll.manage');
$day       = static fn(?string $date): string => $date === null ? '' : date('M j, Y', (int) strtotime($date));
$button    = static fn(string $path, string $title, string $label, string $icon): string => !$canManage ? '' : '<button type="button" class="btn btn-sm btn-outline-secondary" data-form-url="' . htmlspecialchars("{$url}/{$path}") . "\" data-form-title=\"{$title}\" data-form-size=\"modal-lg\"><i class=\"pi {$icon} me-1\"></i> {$label}</button>";
?>
<div id="erp-payroll-employee" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-user me-2 text-primary"></i><?php echo htmlspecialchars($employee['name']); ?></h1>
      <p class="vtx-page-desc"><?php echo htmlspecialchars(implode(', ', array_filter([$employee['number'], $employee['job_title']]))); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/payroll/employees">All Employees</a>
      <?php if (Auth::can('erp.hr.view')): ?><a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/hr/employees/<?php echo htmlspecialchars($employee['id']); ?>">Open in HR</a><?php endif; ?>
    </div>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Salary</h2><span class="cell-muted">From the contracts in HR</span></div>
    <?php if ($contracts === []): ?>
    <div class="vtx-panel-body cell-muted">No contract yet, so nothing is paid.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Contract</th><th>From</th><th>To</th><th class="erp-num">Salary</th></tr></thead>
        <tbody>
          <?php foreach ($contracts as $row): ?>
          <tr>
            <td class="cell-primary"><?php echo Contracts::TYPES[$row['type']]; ?></td><td class="erp-nowrap"><?php echo $day($row['starts_on']); ?></td><td class="erp-nowrap"><?php echo $day($row['ends_on']) ?: 'No end'; ?></td>
            <td class="erp-num"><?php echo $row['salary'] === null ? '<span class="vtx-tag warning">Missing</span>' : htmlspecialchars(Money::format($row['salary'])) . ' ' . Contracts::PER[$row['salary_per']]; ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Allowances and deductions</h2><?php echo $button('components/form', 'New Component', 'Add', 'pi-plus'); ?></div>
    <?php if ($components === []): ?>
    <div class="vtx-panel-body cell-muted">None besides the salary.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Name</th><th>Paid</th><th>From</th><th>To</th><th class="erp-num">Amount</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($components as $row): $isOver = $row['ends_on'] !== null && $row['ends_on'] < date('Y-m-d'); ?>
          <tr>
            <td class="cell-primary"><?php echo htmlspecialchars($row['name']); ?><?php if ($row['kind'] === 'deduction'): ?> <span class="cell-muted">(deduction)</span><?php endif; ?></td>
            <td class="cell-muted"><?php echo PaySetup::BASES[$row['basis']]; ?></td>
            <td class="erp-nowrap"><?php echo $day($row['starts_on']); ?></td>
            <td class="erp-nowrap"><?php echo $day($row['ends_on']) ?: 'No end'; ?><?php if ($isOver): ?> <span class="vtx-tag">Over</span><?php endif; ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['amount'])); ?></td>
            <td><?php if ($canManage): ?><div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="<?php echo htmlspecialchars("{$url}/components/{$row['id']}/form"); ?>" data-form-title="Edit Component" data-form-size="modal-lg"><i class="pi pi-edit"></i></button>
              <?php $drop = ["pay-{$row['id']}", "{$url}/components/{$row['id']}/delete", 'Delete', "Delete \"{$row['name']}\" here for good? If it only stops being paid, enter an end instead."]; require dirname(__DIR__, 2) . '/erp-hr/admin/_drop.php'; ?>
            </div><?php endif; ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Income tax</h2><?php echo $button('tax', 'Tax Status', 'Set', 'pi-edit'); ?></div>
    <?php if ($profiles === []): ?>
    <div class="vtx-panel-body cell-muted">No tax status yet. Employees and casual workers need one before they can be paid.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>From year</th><th>Status</th><th>How it is taxed</th><th class="erp-num">Net income before</th><th class="erp-num">Tax before</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($profiles as $row): ?>
          <tr>
            <td class="cell-primary"><?php echo (int) $row['year']; ?></td>
            <td><?php echo htmlspecialchars($row['status'] ?: 'Not known'); ?></td>
            <td class="cell-muted"><?php echo $row['treatment'] === '' ? 'As the contract says' : WageTax::TREATMENTS[$row['treatment']]; ?><?php echo $row['annualise'] ? ', scaled to twelve months' : ''; ?></td>
            <td class="erp-num"><?php echo Money::isZero($row['prior_net']) ? '' : htmlspecialchars(Money::format($row['prior_net'])); ?></td>
            <td class="erp-num"><?php echo Money::isZero($row['prior_tax']) ? '' : htmlspecialchars(Money::format($row['prior_tax'])); ?></td>
            <td><?php if ($canManage): ?><div class="cell-actions"><button type="button" class="vtx-icon-btn" title="Edit" data-form-url="<?php echo htmlspecialchars("{$url}/tax?year={$row['year']}"); ?>" data-form-title="Tax Status" data-form-size="modal-lg"><i class="pi pi-edit"></i></button></div><?php endif; ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Social security</h2><?php echo $schemes === [] ? '' : $button('schemes', 'Social Security', 'Change', 'pi-edit'); ?></div>
    <div class="vtx-panel-body">
      <?php if ($schemes === []): ?><span class="cell-muted">No schemes are set up.</span><?php endif; ?>
      <?php foreach ($schemes as $id => $name): ?><span class="vtx-tag me-1 <?php echo isset($excluded[$id]) ? '' : 'success'; ?>"><?php echo htmlspecialchars($name . (isset($excluded[$id]) ? ': no' : '')); ?></span><?php endforeach; ?>
    </div>
  </div>

  <?php if ($slips !== []): ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Latest payslips</h2></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Payroll</th><th>Number</th><th class="erp-num">Gross</th><th class="erp-num">Income tax</th><th class="erp-num">Net</th></tr></thead>
        <tbody>
          <?php foreach ($slips as $row): ?>
          <tr>
            <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/payroll/slips/<?php echo htmlspecialchars($row['id']); ?>"><?php echo Runs::title($row); ?></a></td><td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($row['number']); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['gross'])); ?></td><td class="erp-num"><?php echo htmlspecialchars(Money::format($row['tax'])); ?></td><td class="erp-num"><?php echo htmlspecialchars(Money::format($row['net'])); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>
