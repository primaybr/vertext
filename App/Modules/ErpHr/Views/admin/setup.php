<?php
use App\Modules\ErpHr\Leaves;
use App\Modules\ErpHr\WorkDays;
$base = "{$baseUrl}/admin/erp/hr/setup";
$edit = static fn(string $path, string $title): string => '<button type="button" class="vtx-icon-btn" title="Edit" data-form-url="' . htmlspecialchars("{$base}/{$path}/form") . "\" data-form-title=\"{$title}\" data-form-size=\"modal-md\"><i class=\"pi pi-edit\"></i></button>";
$add  = static fn(string $path, string $title): string => '<button type="button" class="btn btn-sm btn-outline-secondary" data-form-url="' . htmlspecialchars("{$base}/{$path}/form") . "\" data-form-title=\"{$title}\" data-form-size=\"modal-md\"><i class=\"pi pi-plus me-1\"></i> Add</button>";
?>
<div id="erp-hr-setup" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-settings me-2 text-primary"></i>HR Setup</h1>
      <p class="vtx-page-desc">Usual working days: <?php echo WorkDays::describe($workDays); ?>.</p>
    </div>
    <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($base); ?>/work-days" data-form-title="Working Days" data-form-size="modal-md"><i class="pi pi-edit me-1"></i> Working Days</button>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Departments</h2><?php echo $add('departments', 'New Department'); ?></div>
    <?php if ($departments === []): ?>
    <div class="vtx-panel-body cell-muted">No departments yet.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Code</th><th>Name</th><th class="erp-num">Employees</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($departments as $row): ?>
          <tr>
            <td><code><?php echo htmlspecialchars($row['code']); ?></code></td>
            <td class="cell-primary"><?php echo htmlspecialchars($row['name']); ?></td>
            <td class="erp-num"><a href="{{baseUrl}}/admin/erp/hr?department=<?php echo htmlspecialchars($row['id']); ?>"><?php echo (int) $row['people']; ?></a></td>
            <td><div class="cell-actions"><?php echo $edit("departments/{$row['id']}", 'Edit Department'); $drop = ["department-{$row['id']}", "{$base}/departments/{$row['id']}/delete", 'Delete department', "Move \"{$row['name']}\" to the trash?"]; require __DIR__ . '/_drop.php'; ?></div></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Leave types</h2><?php echo $add('leave-types', 'New Leave Type'); ?></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Code</th><th>Name</th><th class="erp-num">Days per year</th><th>Paid</th><th>Approval</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($types as $row): ?>
          <tr>
            <td><code><?php echo htmlspecialchars($row['code']); ?></code></td>
            <td class="cell-primary"><?php echo htmlspecialchars($row['name']); ?></td>
            <td class="erp-num"><?php echo $row['days_per_year'] === null ? 'No limit' : Leaves::number($row['days_per_year']); ?></td>
            <td><?php echo $row['is_paid'] ? 'Yes' : 'No'; ?></td>
            <td><?php echo $row['needs_approval'] ? 'Needed' : 'Not needed'; ?></td>
            <td><div class="cell-actions"><?php echo $edit("leave-types/{$row['id']}", 'Edit Leave Type'); $drop = ["type-{$row['id']}", "{$base}/leave-types/{$row['id']}/delete", 'Delete leave type', "Move \"{$row['name']}\" to the trash? Leave that was entered stays."]; require __DIR__ . '/_drop.php'; ?></div></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="vtx-panel">
    <div class="vtx-panel-head">
      <h2 class="vtx-panel-title">Holidays <?php echo $year; ?></h2>
      <div class="d-flex gap-2">
        <a class="btn btn-sm btn-outline-secondary" href="?year=<?php echo $year - 1; ?>"><?php echo $year - 1; ?></a>
        <a class="btn btn-sm btn-outline-secondary" href="?year=<?php echo $year + 1; ?>"><?php echo $year + 1; ?></a>
        <?php echo $add('holidays', 'New Holiday'); ?>
      </div>
    </div>
    <?php if ($holidays === []): ?>
    <div class="vtx-panel-body cell-muted">No holidays in <?php echo $year; ?> yet. Add them before leave is entered, so they are not counted as days taken.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <tbody>
          <?php foreach ($holidays as $row): ?>
          <tr>
            <td class="erp-nowrap"><?php echo date('D, M j', (int) strtotime($row['holiday_on'])); ?></td>
            <td class="cell-primary"><?php echo htmlspecialchars($row['name']); ?></td>
            <td><div class="cell-actions"><?php echo $edit("holidays/{$row['id']}", 'Edit Holiday'); $drop = ["holiday-{$row['id']}", "{$base}/holidays/{$row['id']}/delete", 'Delete holiday', "Delete \"{$row['name']}\"?"]; require __DIR__ . '/_drop.php'; ?></div></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>
