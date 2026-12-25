<?php
/* A table of $leaves. $showEmployee; $mayCancel(array $leave): bool; $cancelUrl(string $id): string */
use App\Modules\ErpHr\Leaves;
?>
<div class="vtx-table-wrap">
  <table class="vtx-table">
    <thead><tr><?php if ($showEmployee): ?><th>Employee</th><?php endif; ?><th>Type</th><th>From</th><th>To</th><th class="erp-num">Days</th><th>Reason</th><th>Status</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($leaves as $leave): ?>
      <tr>
        <?php if ($showEmployee): ?><td class="cell-primary"><a href="{{baseUrl}}/admin/erp/hr/employees/<?php echo htmlspecialchars($leave['employee_id']); ?>"><?php echo htmlspecialchars($leave['employee']); ?></a></td><?php endif; ?>
        <td><?php echo htmlspecialchars($leave['type']); ?></td>
        <td class="erp-nowrap"><?php echo date('M j, Y', (int) strtotime($leave['starts_on'])); ?></td>
        <td class="erp-nowrap"><?php echo date('M j, Y', (int) strtotime($leave['ends_on'])); ?></td>
        <td class="erp-num"><?php echo Leaves::number($leave['days']); ?></td>
        <td class="cell-muted"><?php echo nl2br(htmlspecialchars($leave['reason'])); ?></td>
        <td class="erp-nowrap"><span class="vtx-tag <?php echo ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'error'][$leave['status']] ?? ''; ?>"><?php echo Leaves::STATUSES[$leave['status']]; ?></span></td>
        <td><div class="cell-actions"><?php if (in_array($leave['status'], ['pending', 'approved'], true) && $mayCancel($leave)) { $drop = ["cancel-{$leave['id']}", $cancelUrl($leave['id']), 'Cancel leave', 'Cancel this leave? The days are free again.']; require __DIR__ . '/_drop.php'; } ?></div></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
