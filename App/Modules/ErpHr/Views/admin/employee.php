<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpHr\Contracts;
use App\Modules\ErpHr\Leaves;
use App\Modules\ErpHr\WorkDays;
$url       = "{$baseUrl}/admin/erp/hr/employees/{$employee['id']}";
$today     = date('Y-m-d');
$day       = static fn(?string $date): string => $date === null ? '' : date('M j, Y', (int) strtotime($date));
$canManage = Auth::can('erp.hr.manage');
$canLeave  = Auth::can('erp.hr.leave');
$canSalary = Auth::can('erp.hr.salary');
$hasLeft   = $employee['left_on'] !== null && $employee['left_on'] < $today;
$facts     = array_filter([
    'Department' => $employee['department'] ?? '', 'Reports to' => $employee['manager'] ?? '', 'Email' => $employee['email'], 'Phone' => $employee['phone'],
    'First day' => $day($employee['joined_on']), 'Last day' => $day($employee['left_on']) . ($employee['leaving_reason'] === '' ? '' : ", {$employee['leaving_reason']}"),
    'Working days' => WorkDays::describe($employee['work_days'] ?: $usualDays), 'User account' => $employee['account'] ?? '',
], static fn(string $value): bool => $value !== '');
?>
<div id="erp-hr-employee" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-user me-2 text-primary"></i><?php echo htmlspecialchars($employee['name']); ?></h1>
      <p class="vtx-page-desc"><span class="me-2"><?php echo htmlspecialchars($employee['number']); ?></span><span class="me-2"><?php echo htmlspecialchars($employee['job_title']); ?></span>
        <span class="vtx-tag <?php echo $hasLeft ? '' : 'success'; ?>"><?php echo $hasLeft ? 'Left' : 'Working here'; ?></span></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/hr">All Employees</a>
      <?php if ($canManage && $contracts === [] && $leaves === []) { $stepUrl = "{$url}/delete"; $step = ['employee-delete', 'Delete', 'pi-trash', 'btn-outline-secondary', 'Delete employee', 'Move this employee to the trash? For somebody who leaves, enter a last day instead.']; require dirname(__DIR__, 2) . '/erp-core/admin/_step.php'; } ?>
      <?php if ($canManage && $employee['left_on'] !== null) { $stepUrl = "{$url}/stay"; $step = ['employee-stay', 'Undo Leaving', 'pi-refresh', 'btn-outline-secondary', 'Undo leaving', 'Remove the last day? The contract keeps its end.']; require dirname(__DIR__, 2) . '/erp-core/admin/_step.php'; } ?>
      <?php if ($canManage): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/leaving" data-form-title="Last Day" data-form-size="modal-md"><i class="pi pi-log-out me-1"></i> Last Day</button><?php endif; ?>
      <?php if (Auth::can('erp.hr.private')): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/private" data-form-title="Private Data" data-form-size="modal-lg"><i class="pi pi-lock me-1"></i> Private Data</button><?php endif; ?>
      <?php if ($canManage): ?><button type="button" class="btn btn-primary" data-form-url="<?php echo htmlspecialchars($url); ?>/form" data-form-title="Edit Employee" data-form-size="modal-lg"><i class="pi pi-edit me-1"></i> Edit</button><?php endif; ?>
    </div>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <tbody>
          <?php foreach ($facts as $label => $value): ?>
          <tr><td class="cell-muted erp-nowrap"><?php echo $label; ?></td><td><?php echo htmlspecialchars($value); ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($employee['notes'] !== ''): ?><div class="vtx-panel-body cell-muted"><?php echo nl2br(htmlspecialchars($employee['notes'])); ?></div><?php endif; ?>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head">
      <h2 class="vtx-panel-title">Contracts</h2>
      <?php if ($canManage): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/contracts/form" data-form-title="New Contract" data-form-size="modal-lg"><i class="pi pi-plus me-1"></i> Add</button><?php endif; ?>
    </div>
    <?php if ($contracts === []): ?>
    <div class="vtx-panel-body cell-muted">No contract yet.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Type</th><th>From</th><th>To</th><?php if ($canSalary): ?><th class="erp-num">Salary</th><?php endif; ?><th>Note</th><th></th><th></th></tr></thead>
        <tbody>
          <?php foreach ($contracts as $contract): $id = $contract['id']; ?>
          <tr>
            <td class="cell-primary"><?php echo Contracts::TYPES[$contract['type']]; ?></td>
            <td class="erp-nowrap"><?php echo $day($contract['starts_on']); ?></td>
            <td class="erp-nowrap"><?php echo $day($contract['ends_on']) ?: 'No end'; ?></td>
            <?php if ($canSalary): ?><td class="erp-num"><?php echo $contract['salary'] === null ? '-' : htmlspecialchars(Money::withSymbol($contract['salary'])) . ' ' . Contracts::PER[$contract['salary_per']]; ?></td><?php endif; ?>
            <td class="cell-muted"><?php echo nl2br(htmlspecialchars($contract['note'])); ?></td>
            <td><?php if ($contract['starts_on'] <= $today && ($contract['ends_on'] ?? $today) >= $today): ?><span class="vtx-tag success">Current</span><?php elseif ($contract['starts_on'] > $today): ?><span class="vtx-tag info">Coming up</span><?php endif; ?></td>
            <td><?php if ($canManage): ?><div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit contract" data-form-url="<?php echo htmlspecialchars("{$url}/contracts/{$id}/form"); ?>" data-form-title="Edit Contract" data-form-size="modal-lg"><i class="pi pi-edit"></i></button>
              <?php $drop = ["contract-{$id}", "{$url}/contracts/{$id}/delete", 'Delete contract', 'Delete this contract for good? Only do this if it was entered by mistake.']; require __DIR__ . '/_drop.php'; ?>
            </div><?php endif; ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="vtx-panel">
    <div class="vtx-panel-head">
      <h2 class="vtx-panel-title">Leave</h2>
      <?php if ($canLeave): ?><div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/quota" data-form-title="Change Quota" data-form-size="modal-md">Change Quota</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/hr/leave/form?employee=<?php echo htmlspecialchars($employee['id']); ?>" data-form-title="New Leave" data-form-size="modal-md"><i class="pi pi-plus me-1"></i> Add</button>
      </div><?php endif; ?>
    </div>
    <?php if ($quotas !== []) { require __DIR__ . '/_quotas.php'; } ?>
    <?php if ($adjustments !== []): ?>
    <div class="vtx-panel-body cell-muted">
      <?php foreach ($adjustments as $row): ?><div><?php echo htmlspecialchars($row['type'] . ': ' . ((float) $row['days'] > 0 ? '+' : '') . Leaves::number($row['days']) . ', ' . $row['reason']); ?></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($leaves !== []) { $showEmployee = false; $mayCancel = static fn(array $leave): bool => $canLeave; $cancelUrl = static fn(string $id): string => "{$baseUrl}/admin/erp/hr/leave/{$id}/cancel"; require __DIR__ . '/_leaves.php'; } ?>
  </div>
</div>
