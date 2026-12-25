<?php
use App\Modules\ErpCore\Money;
use App\Modules\ErpPurchasing\Orders;
$tones = ['draft' => 'warning', 'pending' => 'warning', 'confirmed' => 'success', 'closed' => '', 'cancelled' => ''];
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-shopping-cart me-2 text-primary"></i>Purchase Orders</h1>
    <p class="vtx-page-desc">What you order from suppliers. Receipts and bills are entered from the order.</p>
  </div>
  <?php if (\App\CMS\Auth::can('erp.purchasing.orders')): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/purchasing/orders/form" data-form-title="New Purchase Order" data-form-size="modal-xl"><i class="pi pi-plus me-1"></i> Add Order</button>
  <?php endif; ?>
</div>

<?php $path = '/admin/erp/purchasing'; $panel = 'erp-purchase-orders'; $placeholder = 'Number, supplier, or reference'; $keep = ['status' => $status]; require dirname(__DIR__, 2) . '/erp-core/admin/_search.php'; ?>

<div class="vtx-panel" id="erp-purchase-orders" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach (['' => 'All'] + Orders::STATUSES as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/purchasing?<?php echo htmlspecialchars(http_build_query(array_filter(['status' => $key, 'search' => $search]))); ?>" class="vtx-filter-tab <?php echo $key === $status ? 'active' : ''; ?>"><?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span></a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($orders)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-shopping-cart"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' ? 'No orders here' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Date</th><th>Number</th><th>Supplier</th><th>Expected</th><th class="erp-num">Total</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($orders as $order): $late = $order['status'] === 'confirmed' && $order['expected_on'] !== null && $order['expected_on'] < date('Y-m-d'); ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($order['order_date'])); ?></td>
          <td class="cell-primary erp-nowrap"><a href="{{baseUrl}}/admin/erp/purchasing/orders/<?php echo htmlspecialchars($order['id']); ?>"><?php echo htmlspecialchars($order['number'] ?? 'Draft'); ?></a></td>
          <td><?php echo htmlspecialchars($order['supplier']); ?></td>
          <td class="erp-nowrap <?php echo $late ? 'text-danger' : 'cell-muted'; ?>"><?php echo $order['expected_on'] === null ? '' : date('M j, Y', (int) strtotime($order['expected_on'])); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::format($order['total'])); ?></td>
          <td><span class="vtx-tag <?php echo $tones[$order['status']]; ?>"><?php echo Orders::STATUSES[$order['status']]; ?></span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'orders'; $query = ['status' => $status, 'search' => $search]; require dirname(__DIR__, 2) . '/erp-core/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
