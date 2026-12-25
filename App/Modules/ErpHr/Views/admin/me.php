<?php
use App\Modules\ErpHr\Attendance;
$time = static fn(?string $at): string => $at === null ? '' : substr($at, 11, 5);
?>
<div id="erp-hr-me" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-user me-2 text-primary"></i>My Time</h1>
      <p class="vtx-page-desc"><?php echo $employee === null ? 'Your attendance and leave.' : htmlspecialchars($employee['name'] . ', ' . $employee['number']); ?></p>
    </div>
    <?php if ($employee !== null): ?>
    <div class="d-flex flex-wrap gap-2">
      <button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/hr/me/leave" data-form-title="Ask for Leave" data-form-size="modal-md"><i class="pi pi-calendar me-1"></i> Ask for Leave</button>
      <?php if ($open !== null || $today === null): ?>
      <form method="POST" action="{{baseUrl}}/admin/erp/hr/me/clock" data-ajax-form data-ajax-panel="erp-hr-me">
        <input type="hidden" name="csrf_token" value="{{csrf_token}}">
        <button type="submit" class="btn btn-primary"><?php echo $open === null ? 'Clock In' : 'Clock Out'; ?></button>
      </form>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($employee === null): ?>
  <div class="vtx-alert vtx-alert-warning">Your user account belongs to no employee. Ask HR to link it.</div>
  <?php else: ?>
  <?php if ($open !== null): ?><div class="vtx-alert vtx-alert-info mb-3">At work since <?php echo $time($open['clock_in']); ?>.</div><?php endif; ?>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Leave</h2></div>
    <?php if ($quotas !== []) { require __DIR__ . '/_quotas.php'; } ?>
    <?php if ($leaves !== []) { $showEmployee = false; $mayCancel = static fn(array $leave): bool => $leave['status'] === 'pending' || $leave['starts_on'] > date('Y-m-d'); $cancelUrl = static fn(string $id): string => "{$baseUrl}/admin/erp/hr/me/leave/{$id}/cancel"; require __DIR__ . '/_leaves.php'; } ?>
  </div>

  <div class="vtx-panel">
    <div class="vtx-panel-head">
      <h2 class="vtx-panel-title">Attendance</h2>
      <?php if ($summary !== null): ?><span class="cell-muted">This month: <?php echo $summary['present']; ?> of <?php echo $summary['work_days']; ?> working days so far, <?php echo Attendance::hours($summary['minutes']); ?> hours</span><?php endif; ?>
    </div>
    <?php if ($days === []): ?>
    <div class="vtx-panel-body cell-muted">Nothing recorded yet.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Date</th><th>Status</th><th>From</th><th>To</th><th class="erp-num">Hours</th></tr></thead>
        <tbody>
          <?php foreach ($days as $row): ?>
          <tr>
            <td class="erp-nowrap"><?php echo date('D, M j, Y', (int) strtotime($row['work_date'])); ?></td>
            <td><span class="vtx-tag <?php echo $row['status'] === 'present' ? 'success' : 'error'; ?>"><?php echo Attendance::STATUSES[$row['status']]; ?></span></td>
            <td><?php echo $time($row['clock_in']); ?></td>
            <td><?php echo $time($row['clock_out']); ?></td>
            <td class="erp-num"><?php echo Attendance::hours($row['minutes'] === null ? null : (int) $row['minutes']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
