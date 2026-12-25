<?php
use App\Modules\ErpCore\Money;
use App\Modules\ErpPayroll\PaySetup;
$base = "{$baseUrl}/admin/erp/payroll/setup";
$drop = [];
$day  = static fn(string $date): string => date('M j, Y', (int) strtotime($date));
$edit = static fn(string $path, string $title, string $icon = 'pi-edit', string $size = 'modal-lg'): string => '<button type="button" class="vtx-icon-btn" title="' . $title . '" data-form-url="' . htmlspecialchars("{$base}/{$path}") . "\" data-form-title=\"{$title}\" data-form-size=\"{$size}\"><i class=\"pi {$icon}\"></i></button>";
$add  = static fn(string $path, string $title, string $size = 'modal-lg'): string => '<button type="button" class="btn btn-sm btn-outline-secondary" data-form-url="' . htmlspecialchars("{$base}/{$path}/form") . "\" data-form-title=\"{$title}\" data-form-size=\"{$size}\"><i class=\"pi pi-plus me-1\"></i> Add</button>";
$dropView = dirname(__DIR__, 2) . '/erp-hr/admin/_drop.php';
?>
<div id="erp-payroll-setup" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-settings me-2 text-primary"></i>Payroll Setup</h1>
      <p class="vtx-page-desc">What is paid, and the rates set by law. Each rate counts from its date on, so earlier payrolls keep theirs.</p>
    </div>
    <?php if ($isEmpty): ?><button type="button" class="btn btn-primary" data-form-url="<?php echo htmlspecialchars($base); ?>/preset" data-form-title="Fill In Rates" data-form-size="modal-md"><i class="pi pi-download me-1"></i> Fill In Rates</button><?php endif; ?>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Pay components</h2><?php echo $add('components', 'New Component'); ?></div>
    <?php if ($components === []): ?>
    <div class="vtx-panel-body cell-muted">Only salaries are paid.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Code</th><th>Name</th><th>Kind</th><th>Paid</th><th>Booked to</th><th>Income tax</th><th>Social security</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($components as $row): ?>
          <tr>
            <td><code><?php echo htmlspecialchars($row['code']); ?></code></td>
            <td class="cell-primary"><?php echo htmlspecialchars($row['name']); ?></td>
            <td><?php echo PaySetup::KINDS[$row['kind']]; ?></td>
            <td class="cell-muted"><?php echo PaySetup::BASES[$row['basis']]; ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($row['account_code'] === null ? 'Salaries' : "{$row['account_code']} {$row['account']}"); ?></td>
            <td><?php echo $row['affects_tax'] ? 'Counts' : 'No'; ?></td>
            <td><?php echo $row['in_wage'] ? 'Counts' : 'No'; ?></td>
            <td><div class="cell-actions"><?php echo $edit("components/{$row['id']}/form", 'Edit Component'); $drop = ["component-{$row['id']}", "{$base}/components/{$row['id']}/delete", 'Delete component', "Move \"{$row['name']}\" to the trash? Payslips keep it."]; require $dropView; ?></div></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Social security</h2><?php echo $add('schemes', 'New Scheme'); ?></div>
    <?php if ($schemes === []): ?>
    <div class="vtx-panel-body cell-muted">No schemes yet.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Scheme</th><th class="erp-num">Company</th><th class="erp-num">Employee</th><th class="erp-num">On a wage of</th><th>Source</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($schemes as $row): ?>
          <tr class="erp-section">
            <td colspan="5"><?php echo htmlspecialchars("{$row['code']} {$row['name']}"); ?></td>
            <td><div class="cell-actions"><?php echo $edit("schemes/{$row['id']}/rate", 'New Rate', 'pi-plus') . $edit("schemes/{$row['id']}/form", 'Edit Scheme'); $drop = ["scheme-{$row['id']}", "{$base}/schemes/{$row['id']}/delete", 'Delete scheme', "Move \"{$row['name']}\" to the trash? Nobody pays into it from the next calculation on."]; require $dropView; ?></div></td>
          </tr>
          <?php foreach ($rates[$row['id']] ?? [] as $rate): $limits = array_filter([$rate['wage_min'] === null ? '' : 'at least ' . Money::format($rate['wage_min']), $rate['wage_max'] === null ? '' : 'at most ' . Money::format($rate['wage_max'])]); ?>
          <tr>
            <td class="erp-nowrap">From <?php echo $day($rate['valid_from']); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::plain($rate['employer_rate'])); ?>%</td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::plain($rate['employee_rate'])); ?>%</td>
            <td class="erp-num"><?php echo htmlspecialchars(implode(', ', $limits) ?: 'any amount'); ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($rate['source']); ?></td>
            <td><div class="cell-actions"><?php $drop = ["rate-{$rate['id']}", "{$base}/rates/{$rate['id']}/delete", 'Delete rate', 'Delete this rate for good? The one before it counts again.']; require $dropView; ?></div></td>
          </tr>
          <?php endforeach; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="vtx-panel">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Income tax tables</h2><?php echo $add('taxes', 'New Tax Table', 'modal-xl'); ?></div>
    <?php if ($taxes === []): ?>
    <div class="vtx-panel-body cell-muted">No tax table yet, so no income tax is withheld.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Valid from</th><th>Source</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($taxes as $row): ?>
          <tr>
            <td class="cell-primary erp-nowrap"><?php echo $day($row['valid_from']); ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($row['source']); ?></td>
            <td><div class="cell-actions"><?php echo $edit("taxes/{$row['id']}/form", 'Edit Tax Table', 'pi-edit', 'modal-xl'); $drop = ["tax-{$row['id']}", "{$base}/taxes/{$row['id']}/delete", 'Delete tax table', 'Delete this table for good? The one before it counts again.']; require $dropView; ?></div></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>
