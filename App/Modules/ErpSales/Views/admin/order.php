<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpSales\Invoices;
use App\Modules\ErpSales\Orders;
use App\Modules\ErpSales\Deliveries;
$base     = $baseUrl . '/admin/erp/sales';
$url      = "{$base}/orders/{$order['id']}";
$status   = $order['status'];
$canWrite = Auth::can('erp.sales.orders');
$steps    = [];
if ($canWrite) {
    if ($status === 'draft') {
        if ($order['number'] === null) {
            $steps['quote'] = ['Make Quote', 'pi-send', 'btn-outline-secondary', 'Make quote', 'Give this a quote number? Then print it, or save it as PDF, and send it to the customer.'];
        }
        $steps['submit'] = ['Confirm', 'pi-check', 'btn-primary', 'Confirm order', 'Confirm this order? It gets a number, or goes to approval first if your rules ask for it.'];
        if ($order['number'] === null && $order['quote_number'] === null) {
            $steps['delete'] = ['Delete', 'pi-trash', 'btn-outline-secondary', 'Delete draft', 'Delete this draft? This cannot be undone.'];
        }
    }
    if ($status === 'quoted') {
        $steps['submit']  = ['Accepted', 'pi-check', 'btn-primary', 'Quote accepted', 'Did the customer accept? This makes it an order with a number of its own.'];
        $steps['decline'] = ['Declined', 'pi-times', 'btn-outline-secondary', 'Quote declined', 'Mark this quote as declined?'];
    }
    if (in_array($status, ['quoted', 'declined', 'pending'], true) || ($status === 'confirmed' && $deliveries === [] && $invoices === [])) {
        $steps['draft'] = ['Change', 'pi-edit', 'btn-outline-secondary', 'Change order', 'Make this a draft again? It has to be confirmed once more afterwards.'];
    }
    if ($status === 'confirmed' && ($delivered || $invoiced)) {
        $steps['close'] = ['Close', 'pi-archive', 'btn-outline-secondary', 'Close order', 'Close this order? Nothing more can be delivered or invoiced for it.'];
    }
    if (($status === 'confirmed' && !$delivered && !$invoiced) || $status === 'pending' || ($status === 'draft' && ($order['number'] ?? $order['quote_number']) !== null)) {
        $steps['cancel'] = ['Cancel Order', 'pi-times', 'btn-outline-secondary', 'Cancel order', 'Cancel this for good?'];
    }
    if ($status === 'closed') {
        $steps['reopen'] = ['Reopen', 'pi-refresh', 'btn-outline-secondary', 'Reopen order', 'Open this order again for deliveries and invoices?'];
    }
}
$tag = ['confirmed' => 'success', 'quoted' => 'info', 'draft' => 'warning', 'pending' => 'warning'][$status] ?? '';
$qty = static fn(string $value, array $line): string => htmlspecialchars(trim(Money::plain($value) . " {$line['unit']}"));
?>
<div id="erp-sales-order" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-tag me-2 text-primary"></i><?php echo htmlspecialchars($order['number'] ?? $order['quote_number'] ?? 'Draft'); ?></h1>
      <p class="vtx-page-desc"><?php echo htmlspecialchars($order['customer_name'] ?: $order['customer']); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($base); ?>">All Orders</a>
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($url); ?>/print" target="_blank" rel="noopener">Print</a>
      <?php if ($canWrite && $status === 'draft'): ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/form" data-form-title="Edit Draft" data-form-size="modal-xl"><i class="pi pi-edit me-1"></i> Edit</button>
      <?php endif; ?>
      <?php foreach (array_reverse($steps, true) as $name => $parts) { $stepUrl = "{$url}/{$name}"; $step = ["order-{$name}", ...$parts]; require dirname(__DIR__, 2) . '/erp-core/admin/_step.php'; } ?>
      <?php if ($status === 'confirmed'): ?>
      <?php if ($delivered && Auth::can('erp.sales.deliver')): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/return" data-form-title="Take Goods Back" data-form-size="modal-lg"><i class="pi pi-arrow-down me-1"></i> Return</button><?php endif; ?>
      <?php if ($invoiced && Auth::can('erp.sales.invoices')): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars("{$base}/invoices/new/credit?order={$order['id']}"); ?>" data-form-title="New Credit Note" data-form-size="modal-xl">Credit Note</button><?php endif; ?>
      <?php if ($toInvoice && Auth::can('erp.sales.invoices')): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars("{$base}/invoices/new/invoice?order={$order['id']}"); ?>" data-form-title="New Invoice" data-form-size="modal-xl"><i class="pi pi-file me-1"></i> Write Invoice</button><?php endif; ?>
      <?php if ($toDeliver && Auth::can('erp.sales.deliver')): ?><button type="button" class="btn btn-primary" data-form-url="<?php echo htmlspecialchars($url); ?>/delivery" data-form-title="Deliver Goods" data-form-size="modal-lg"><i class="pi pi-send me-1"></i> Deliver</button><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head">
      <span><?php echo date('M j, Y', (int) strtotime($order['order_date'])); ?>, from <?php echo htmlspecialchars($order['warehouse']); ?><?php echo $order['valid_until'] === null || $order['number'] !== null ? '' : ', valid until ' . date('M j, Y', (int) strtotime($order['valid_until'])); ?><?php echo $order['expected_on'] === null ? '' : ', delivery ' . date('M j, Y', (int) strtotime($order['expected_on'])); ?><?php echo $order['reference'] === '' ? '' : ', their reference ' . htmlspecialchars($order['reference']); ?></span>
      <span class="vtx-tag <?php echo $tag; ?>"><?php echo $status === 'confirmed' && !$toDeliver && !$toInvoice ? 'Complete' : Orders::STATUSES[$status]; ?></span>
    </div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Code</th><th>Description</th><th class="erp-num">Quantity</th><th class="erp-num">Delivered</th><th class="erp-num">Invoiced</th><th class="erp-num">Price</th><th class="erp-num">Discount</th><th>Tax</th><th class="erp-num">Amount</th></tr></thead>
        <tbody>
          <?php foreach ($lines as $line): ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($line['product_code'] ?? $line['account_code'] ?? ''); ?></td>
            <td class="cell-primary"><?php echo htmlspecialchars($line['description']); ?></td>
            <td class="erp-num"><?php echo $qty($line['quantity'], $line); ?></td>
            <td class="erp-num"><?php echo $line['is_stock'] ? $qty($line['delivered_quantity'], $line) : '-'; ?></td>
            <td class="erp-num"><?php echo $qty($line['invoiced_quantity'], $line); ?></td>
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

  <?php if ($deliveries !== []): ?>
  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><span>Deliveries and returns</span></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Date</th><th>Number</th><th>Kind</th><th>Reference</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($deliveries as $row): ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($row['delivery_date'])); ?></td>
            <td class="cell-primary erp-nowrap"><a href="<?php echo htmlspecialchars("{$base}/deliveries/{$row['id']}"); ?>"><?php echo htmlspecialchars($row['number']); ?></a></td>
            <td><?php echo Deliveries::KINDS[$row['kind']]; ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($row['reference']); ?></td>
            <td><span class="vtx-tag <?php echo $row['status'] === 'posted' ? 'success' : ''; ?>"><?php echo ucfirst($row['status']); ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($invoices !== []): ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><span>Invoices and credit notes</span></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Date</th><th>Number</th><th>Kind</th><th>Reference</th><th class="erp-num">Total</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($invoices as $row): ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($row['invoice_date'])); ?></td>
            <td class="cell-primary erp-nowrap"><a href="<?php echo htmlspecialchars("{$base}/invoices/{$row['id']}"); ?>"><?php echo htmlspecialchars($row['number'] ?? 'Draft'); ?></a></td>
            <td><?php echo Invoices::KINDS[$row['kind']]; ?></td>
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
