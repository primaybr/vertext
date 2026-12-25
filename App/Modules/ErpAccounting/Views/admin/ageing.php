<?php use App\Modules\ErpCore\Money; $columns = \App\Modules\ErpAccounting\Reports::BUCKETS + ['total' => 'Total']; $cell = static fn(string $v): string => Money::isZero($v) ? '-' : htmlspecialchars(Money::format($v)); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi <?php echo $side === 'receivables' ? 'pi-log-in' : 'pi-log-out'; ?> me-2 text-primary"></i><?php echo ucfirst($side); ?></h1>
    <p class="vtx-page-desc"><?php echo $side === 'receivables' ? 'What customers owe you' : 'What you owe suppliers'; ?>, by days overdue.</p>
  </div>
  <a class="btn btn-outline-secondary" href="?date=<?php echo htmlspecialchars($date); ?>&amp;export=csv"><i class="pi pi-download me-1"></i> CSV</a>
</div>

<div class="vtx-panel mb-3">
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}/admin/erp/accounting/<?php echo $side; ?>" class="d-flex align-items-center gap-2">
      <label class="vtx-label mb-0" for="ag-date">As of</label>
      <input class="form-control form-control-sm erp-date" type="date" id="ag-date" name="date" value="<?php echo htmlspecialchars($date); ?>">
      <button type="submit" class="btn btn-outline-secondary btn-sm">Show</button>
    </form>
  </div>
</div>

<div class="vtx-panel">
  <?php if ($rows === []): ?>
  <div class="vtx-empty"><div class="vtx-empty-ico"><i class="pi pi-check-circle"></i></div><div class="vtx-empty-title">Nothing is open</div></div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Contact</th><?php foreach ($columns as $label): ?><th class="erp-num"><?php echo $label; ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
        <tr>
          <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/accounting/<?php echo $side . '/' . htmlspecialchars($row['contact_id']); ?>"><?php echo htmlspecialchars($row['contact_name']); ?></a></td>
          <?php foreach ($columns as $key => $label): ?><td class="erp-num"><?php echo $cell($row[$key]); ?></td><?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot><tr class="erp-total"><td>Total</td><?php foreach ($columns as $key => $label): ?><td class="erp-num"><?php echo $cell($totals[$key]); ?></td><?php endforeach; ?></tr></tfoot>
    </table>
  </div>
  <?php endif; ?>
</div>
