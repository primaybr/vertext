<?php use App\Modules\ErpCore\Money; ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-log-out me-2 text-primary"></i>Payments</h1>
    <p class="vtx-page-desc">Money paid to suppliers. Open a bill to pay it, alone or together with others of the same supplier.</p>
  </div>
</div>

<?php $path = '/admin/erp/purchasing/payments'; $panel = 'erp-purchase-payments'; $placeholder = 'Number, supplier, or reference'; $keep = []; require dirname(__DIR__, 2) . '/erp-core/admin/_search.php'; ?>

<div class="vtx-panel" id="erp-purchase-payments" data-ajax-refreshable>
  <?php if (empty($payments)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-log-out"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' ? 'Nothing paid yet' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Date</th><th>Number</th><th>Supplier</th><th>Paid from</th><th>Reference</th><th class="erp-num">Amount</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($payments as $row): ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($row['payment_date'])); ?></td>
          <td class="cell-primary erp-nowrap"><a href="{{baseUrl}}/admin/erp/purchasing/payments/<?php echo htmlspecialchars($row['id']); ?>"><?php echo htmlspecialchars($row['number']); ?></a></td>
          <td><?php echo htmlspecialchars($row['supplier']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($row['account']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($row['reference']); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['amount'])); ?></td>
          <td><span class="vtx-tag <?php echo $row['status'] === 'posted' ? 'success' : ''; ?>"><?php echo ucfirst($row['status']); ?></span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'payments'; $query = ['search' => $search]; require dirname(__DIR__, 2) . '/erp-core/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
