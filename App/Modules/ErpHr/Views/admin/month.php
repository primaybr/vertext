<?php
use App\Modules\ErpHr\Attendance;
$num    = static fn(float|int $days): string => $days == 0 ? '-' : (string) $days;
$filter = htmlspecialchars(http_build_query(array_filter(['month' => $month, 'department' => $department])));
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-calendar me-2 text-primary"></i>Attendance by Month</h1>
    <p class="vtx-page-desc"><?php echo date('F Y', (int) strtotime("{$month}-01")); ?>. "No record" counts working days so far with neither attendance nor leave.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/hr/attendance">By Day</a>
    <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/hr/attendance/month/export?<?php echo $filter; ?>"><i class="pi pi-download me-1"></i> Export</a>
  </div>
</div>

<?php $path = '/admin/erp/hr/attendance/month'; $input = ['month', 'month', $month]; require __DIR__ . '/_filters.php'; ?>

<div class="vtx-panel" id="erp-hr-month">
  <?php if ($rows === []): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-calendar"></i></div>
    <div class="vtx-empty-title">Nobody worked here in this month</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Employee</th><th class="erp-num">Working days</th><th class="erp-num">Present</th><th class="erp-num">Absent</th><th class="erp-num">Paid leave</th><th class="erp-num">Unpaid leave</th><th class="erp-num">No record</th><th class="erp-num">Hours</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
        <tr>
          <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/hr/employees/<?php echo htmlspecialchars($row['id']); ?>"><?php echo htmlspecialchars($row['name']); ?></a> <span class="cell-muted"><?php echo htmlspecialchars($row['number']); ?></span></td>
          <?php foreach (['work_days', 'present', 'absent', 'paid_leave', 'unpaid_leave', 'missing'] as $column): ?><td class="erp-num"><?php echo $num($row[$column]); ?></td><?php endforeach; ?>
          <td class="erp-num"><?php echo $row['minutes'] === 0 ? '-' : Attendance::hours($row['minutes']); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
