<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpPurchasing\Bills;
use App\Modules\ErpPurchasing\Orders;
use App\Modules\ErpPurchasing\Receipts;
$base     = $baseUrl . '/admin/erp/purchasing';
$url      = "{$base}/orders/{$order['id']}";
$status   = $order['status'];
$canWrite = Auth::can('erp.purchasing.orders');
$steps    = [];
if ($canWrite) {
    if ($status === 'draft') {
        $steps['submit'] = ['Confirm', 'pi-check', 'btn-primary', 'Confirm order', 'Confirm this order? It gets a number, or goes to approval first if your rules ask for it.'];
        if ($order['number'] === null) {
            $steps['delete'] = ['Delete', 'pi-trash', 'btn-outline-secondary', 'Delete draft', 'Delete this draft? This cannot be undone.'];
        }
    }
    if ($status === 'pending' || ($status === 'confirmed' && $receipts === [] && $bills === [])) {
        $steps['draft'] = ['Change', 'pi-edit', 'btn-outline-secondary', 'Change order', 'Make this a draft again? It has to be confirmed once more afterwards.'];
    }
    if ($status === 'confirmed' && ($received || $billed)) {
        $steps['close'] = ['Close', 'pi-archive', 'btn-outline-secondary', 'Close order', 'Close this order? Nothing more can be received or billed for it.'];
    }
    if (($status === 'confirmed' && !$received && !$billed) || $status === 'pending' || ($status === 'draft' && $order['number'] !== null)) {
        $steps['cancel'] = ['Cancel Order', 'pi-times', 'btn-outline-secondary', 'Cancel order', 'Cancel this order for good?'];
    }
    if ($status === 'closed') {
        $steps['reopen'] = ['Reopen', 'pi-refresh', 'btn-outline-secondary', 'Reopen order', 'Open this order again for receipts and bills?'];
    }
}
$tag = ['confirmed' => 'success', 'draft' => 'warning', 'pending' => 'warning'][$status] ?? '';
$qty = static fn(string $value, array $line): string => htmlspecialchars(trim(Money::plain($value) . " {$line['unit']}"));
?>
<div id="erp-purchase-order" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-shopping-cart me-2 text-primary"></i><?php echo htmlspecialchars($order['number'] ?? 'Draft Order'); ?></h1>
      <p class="vtx-page-desc"><?php echo htmlspecialchars($order['supplier_name'] ?: $order['supplier']); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($base); ?>">All Orders</a>
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($url); ?>/print" target="_blank" rel="noopener">Print</a>
      <?php if ($canWrite && $status === 'draft'): ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/form" data-form-title="Edit Draft" data-form-size="modal-xl"><i class="pi pi-edit me-1"></i> Edit</button>
      <?php endif; ?>
      <?php foreach (array_reverse($steps, true) as $name => $parts) { $stepUrl = "{$url}/{$name}"; $step = ["order-{$name}", ...$parts]; require dirname(__DIR__, 2) . '/erp-core/admin/_step.php'; } ?>
      <?php if ($status === 'confirmed'): ?>
      <?php if ($received && Auth::can('erp.purchasing.receive')): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/return" data-form-title="Return Goods" data-form-size="modal-lg"><i class="pi pi-arrow-up me-1"></i> Return</button><?php endif; ?>
      <?php if ($billed && Auth::can('erp.purchasing.bills')): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars("{$base}/bills/new/credit?order={$order['id']}"); ?>" data-form-title="New Credit Note" data-form-size="modal-xl">Credit Note</button><?php endif; ?>
      <?php if ($toBill && Auth::can('erp.purchasing.bills')): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars("{$base}/bills/new/bill?order={$order['id']}"); ?>" data-form-title="New Bill" data-form-size="modal-xl"><i class="pi pi-clipboard me-1"></i> Enter Bill</button><?php endif; ?>
      <?php if ($toReceive && Auth::can('erp.purchasing.receive')): ?><button type="button" class="btn btn-primary" data-form-url="<?php echo htmlspecialchars($url); ?>/receipt" data-form-title="Receive Goods" data-form-size="modal-lg"><i class="pi pi-package me-1"></i> Receive</button><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head">
      <span><?php echo date('M j, Y', (int) strtotime($order['order_date'])); ?>, to <?php echo htmlspecialchars($order['warehouse']); ?><?php echo $order['expected_on'] === null ? '' : ', expected ' . date('M j, Y', (int) strtotime($order['expected_on'])); ?><?php echo $order['reference'] === '' ? '' : ', their reference ' . htmlspecialchars($order['reference']); ?></span>
      <span class="vtx-tag <?php echo $tag; ?>"><?php echo $status === 'confirmed' && !$toReceive && !$toBill ? 'Complete' : Orders::STATUSES[$status]; ?></span>
    </div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Code</th><th>Description</th><th class="erp-num">Quantity</th><th class="erp-num">Received</th><th class="erp-num">Billed</th><th class="erp-num">Price</th><th class="erp-num">Discount</th><th>Tax</th><th class="erp-num">Amount</th></tr></thead>
        <tbody>
          <?php foreach ($lines as $line): ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($line['product_code'] ?? $line['account_code'] ?? ''); ?></td>
            <td class="cell-primary"><?php echo htmlspecialchars($line['description']); ?></td>
            <td class="erp-num"><?php echo $qty($line['quantity'], $line); ?></td>
            <td class="erp-num"><?php echo $line['is_stock'] ? $qty($line['received_quantity'], $line) : '-'; ?></td>
            <td class="erp-num"><?php echo $qty($line['billed_quantity'], $line); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($line['unit_price'])); ?></td>
            <td class="erp-num"><?php echo Money::isZero($line['discount']) ? '' : htmlspecialchars(Money::plain($line['discount'])) . '%'; ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($line['tax_name'] ?? ''); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($line['net'])); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <?php $document = $order; $span = 8; require dirname(__DIR__, 2) . '/erp-core/admin/_totals.php'; ?>
      </table>
    </div>
    <?php if ($order['note'] !== ''): ?><div class="vtx-panel-body cell-muted"><?php echo nl2br(htmlspecialchars($order['note'])); ?></div><?php endif; ?>
  </div>

  <?php if ($receipts !== []): ?>
  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><span>Receipts and returns</span></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Date</th><th>Number</th><th>Kind</th><th>Reference</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($receipts as $row): ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($row['receipt_date'])); ?></td>
            <td class="cell-primary erp-nowrap"><a href="<?php echo htmlspecialchars("{$base}/receipts/{$row['id']}"); ?>"><?php echo htmlspecialchars($row['number']); ?></a></td>
            <td><?php echo Receipts::KINDS[$row['kind']]; ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($row['reference']); ?></td>
            <td><span class="vtx-tag <?php echo $row['status'] === 'posted' ? 'success' : ''; ?>"><?php echo ucfirst($row['status']); ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($bills !== []): ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><span>Bills and credit notes</span></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Date</th><th>Number</th><th>Kind</th><th>Supplier's number</th><th class="erp-num">Total</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($bills as $row): ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($row['bill_date'])); ?></td>
            <td class="cell-primary erp-nowrap"><a href="<?php echo htmlspecialchars("{$base}/bills/{$row['id']}"); ?>"><?php echo htmlspecialchars($row['number'] ?? 'Draft'); ?></a></td>
            <td><?php echo Bills::KINDS[$row['kind']]; ?></td>
            <td><?php echo htmlspecialchars($row['reference']); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['total'])); ?></td>
            <td><span class="vtx-tag <?php echo ['draft' => 'warning', 'posted' => 'success', 'reversed' => ''][$row['status']]; ?>"><?php echo ucfirst($row['status']); ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>
