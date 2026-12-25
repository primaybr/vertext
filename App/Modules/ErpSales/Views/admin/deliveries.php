<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-send me-2 text-primary"></i>Deliveries</h1>
    <p class="vtx-page-desc">What was sent for your orders, and what came back. Open an order to deliver goods.</p>
  </div>
</div>

<?php $path = '/admin/erp/sales/deliveries'; $panel = 'erp-sales-deliveries'; $placeholder = 'Number, order, customer, or reference'; $keep = []; require dirname(__DIR__, 2) . '/erp-core/admin/_search.php'; ?>

<div class="vtx-panel" id="erp-sales-deliveries" data-ajax-refreshable>
  <?php if (empty($deliveries)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-send"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' ? 'Nothing delivered yet' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Date</th><th>Number</th><th>Kind</th><th>Order</th><th>Customer</th><th>Warehouse</th><th>Reference</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($deliveries as $row): ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($row['delivery_date'])); ?></td>
          <td class="cell-primary erp-nowrap"><a href="{{baseUrl}}/admin/erp/sales/deliveries/<?php echo htmlspecialchars($row['id']); ?>"><?php echo htmlspecialchars($row['number']); ?></a></td>
          <td><?php echo \App\Modules\ErpSales\Deliveries::KINDS[$row['kind']]; ?></td>
          <td class="erp-nowrap"><a href="{{baseUrl}}/admin/erp/sales/orders/<?php echo htmlspecialchars($row['order_id']); ?>"><?php echo htmlspecialchars($row['order_number']); ?></a></td>
          <td><?php echo htmlspecialchars($row['customer_name']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($row['warehouse']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($row['reference']); ?></td>
          <td><span class="vtx-tag <?php echo $row['status'] === 'posted' ? 'success' : ''; ?>"><?php echo ucfirst($row['status']); ?></span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'documents'; $query = ['search' => $search]; require dirname(__DIR__, 2) . '/erp-core/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
