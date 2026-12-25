<?php
use App\Modules\ErpHr\Attendance;
$canEdit = \App\CMS\Auth::can('erp.hr.attendance');
$isPast  = $date <= date('Y-m-d');
$move    = static fn(string $by): string => '?' . htmlspecialchars(http_build_query(array_filter(['date' => date('Y-m-d', (int) strtotime("{$date} {$by}")), 'department' => $department])));
$filter  = htmlspecialchars(http_build_query(array_filter(['date' => $date, 'department' => $department])));
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-clock me-2 text-primary"></i>Attendance</h1>
    <p class="vtx-page-desc"><?php echo date('l, F j, Y', (int) strtotime($date)); ?><?php echo $holiday === '' ? '' : ', ' . htmlspecialchars($holiday); ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?php echo $move('-1 day'); ?>" aria-label="Previous day"><i class="pi pi-chevron-left"></i></a>
    <a class="btn btn-outline-secondary" href="<?php echo $move('+1 day'); ?>" aria-label="Next day"><i class="pi pi-chevron-right"></i></a>
    <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/hr/attendance/month?month=<?php echo substr($date, 0, 7); ?>">By Month</a>
    <?php if ($canEdit && $isPast): ?>
    <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/hr/attendance/fill?<?php echo $filter; ?>" data-form-title="Fill In the Rest" data-form-size="modal-lg"><i class="pi pi-check me-1"></i> Fill In the Rest</button>
    <?php endif; ?>
  </div>
</div>

<?php $path = '/admin/erp/hr/attendance'; $input = ['date', 'date', $date]; require __DIR__ . '/_filters.php'; ?>

<div class="vtx-panel" id="erp-hr-attendance" data-ajax-refreshable>
  <?php if ($rows === []): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-clock"></i></div>
    <div class="vtx-empty-title">Nobody worked here on this day</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Employee</th><th>Status</th><th>From</th><th>To</th><th class="erp-num">Break</th><th class="erp-num">Hours</th><th>Note</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): $record = $row['record']; $id = htmlspecialchars($row['id']); $onLeave = $row['leave'] !== null && !$row['leave']['is_half'] && !$row['is_off']; ?>
        <tr>
          <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/hr/employees/<?php echo $id; ?>"><?php echo htmlspecialchars($row['name']); ?></a> <span class="cell-muted"><?php echo htmlspecialchars($row['number']); ?></span></td>
          <td class="erp-nowrap">
            <?php if ($row['leave'] !== null && !$row['is_off']): ?><span class="vtx-tag info me-2"><?php echo htmlspecialchars($row['leave']['name']) . ($row['leave']['is_half'] ? ', half a day' : ''); ?></span><?php endif; ?>
            <?php if ($record !== null): ?><span class="vtx-tag <?php echo $record['status'] === 'present' ? 'success' : 'error'; ?>"><?php echo Attendance::STATUSES[$record['status']]; ?></span>
            <?php elseif ($row['is_off']): ?><span class="cell-muted">Day off</span>
            <?php elseif (!$onLeave && $isPast): ?><span class="vtx-tag warning">No record</span><?php endif; ?>
          </td>
          <td><?php echo isset($record['clock_in']) ? substr($record['clock_in'], 11, 5) : ''; ?></td>
          <td class="erp-nowrap"><?php echo isset($record['clock_out']) ? substr($record['clock_out'], 11, 5) . (substr($record['clock_out'], 0, 10) > $date ? ' next day' : '') : ''; ?></td>
          <td class="erp-num"><?php echo empty($record['break_minutes']) ? '' : (int) $record['break_minutes'] . ' min'; ?></td>
          <td class="erp-num"><?php echo Attendance::hours(isset($record['minutes']) ? (int) $record['minutes'] : null); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($record['note'] ?? ''); ?></td>
          <td><?php if ($canEdit && $isPast && !$onLeave): ?><div class="cell-actions">
            <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/erp/hr/attendance/<?php echo $id; ?>/form?date=<?php echo htmlspecialchars($date); ?>" data-form-title="Attendance" data-form-size="modal-lg"><i class="pi pi-edit"></i></button>
            <?php if ($record !== null): ?>
            <form id="clear-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/erp/hr/attendance/<?php echo $id; ?>/clear" hidden>
              <input type="hidden" name="csrf_token" value="{{csrf_token}}"><input type="hidden" name="date" value="<?php echo htmlspecialchars($date); ?>">
            </form>
            <button type="button" class="vtx-icon-btn danger" title="Remove" data-confirm-form="clear-<?php echo $id; ?>" data-confirm-title="Remove record" data-confirm-message="Remove the record of this day?"
                    data-confirm-label="Remove" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
            <?php endif; ?>
          </div><?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
