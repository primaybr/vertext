<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-package me-2 text-primary"></i>Goods Receipts</h1>
    <p class="vtx-page-desc">What arrived for your orders, and what went back. Open an order to receive goods.</p>
  </div>
</div>

<?php $path = '/admin/erp/purchasing/receipts'; $panel = 'erp-purchase-receipts'; $placeholder = 'Number, order, supplier, or delivery note'; $keep = []; require dirname(__DIR__, 2) . '/erp-core/admin/_search.php'; ?>

<div class="vtx-panel" id="erp-purchase-receipts" data-ajax-refreshable>
  <?php if (empty($receipts)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-package"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' ? 'Nothing received yet' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Date</th><th>Number</th><th>Kind</th><th>Order</th><th>Supplier</th><th>Warehouse</th><th>Delivery note</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($receipts as $row): ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($row['receipt_date'])); ?></td>
          <td class="cell-primary erp-nowrap"><a href="{{baseUrl}}/admin/erp/purchasing/receipts/<?php echo htmlspecialchars($row['id']); ?>"><?php echo htmlspecialchars($row['number']); ?></a></td>
          <td><?php echo \App\Modules\ErpPurchasing\Receipts::KINDS[$row['kind']]; ?></td>
          <td class="erp-nowrap"><a href="{{baseUrl}}/admin/erp/purchasing/orders/<?php echo htmlspecialchars($row['order_id']); ?>"><?php echo htmlspecialchars($row['order_number']); ?></a></td>
          <td><?php echo htmlspecialchars($row['supplier_name']); ?></td>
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
