<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpPurchasing\Bills;
$base     = $baseUrl . '/admin/erp/purchasing';
$url      = "{$base}/bills/{$bill['id']}";
$isCredit = $bill['kind'] === 'credit';
$isDraft  = $bill['status'] === 'draft';
$isOpen   = !Money::isZero($open);
$canWrite = Auth::can('erp.purchasing.bills');
?>
<div id="erp-purchase-bill" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-clipboard me-2 text-primary"></i><?php echo htmlspecialchars($bill['number'] ?? 'Draft: ' . Bills::KINDS[$bill['kind']]); ?></h1>
      <p class="vtx-page-desc"><?php echo htmlspecialchars(Bills::KINDS[$bill['kind']] . " {$bill['reference']} from {$bill['supplier']}"); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($base); ?>/bills">All Bills</a>
      <?php if ($bill['order_id'] !== null): ?><a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars("{$base}/orders/{$bill['order_id']}"); ?>">Open Order</a><?php endif; ?>
      <?php if ($journalUrl !== null): ?><a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($journalUrl); ?>">Open Journal</a><?php endif; ?>
      <?php if ($isDraft && $canWrite): ?>
      <?php $stepUrl = "{$url}/delete"; $step = ['bill-delete', 'Delete', 'pi-trash', 'btn-outline-secondary', 'Delete draft', 'Delete this draft? This cannot be undone.']; require dirname(__DIR__, 2) . '/erp-core/admin/_step.php'; ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/form" data-form-title="Edit Draft" data-form-size="modal-xl"><i class="pi pi-edit me-1"></i> Edit</button>
      <?php $stepUrl = "{$url}/post"; $step = ['bill-post', 'Post', 'pi-check', 'btn-primary', 'Post document', 'Post this? It is booked, and can only be reversed afterwards.']; require dirname(__DIR__, 2) . '/erp-core/admin/_step.php'; ?>
      <?php endif; ?>
      <?php if ($bill['status'] === 'posted'): ?>
      <?php if ($canWrite && Money::cmp($open, $bill['total']) === 0): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/reverse" data-form-title="Reverse Document" data-form-size="modal-md"><i class="pi pi-history me-1"></i> Reverse</button><?php endif; ?>
      <?php if (!$isCredit && $isOpen && Auth::can('erp.purchasing.pay')): ?><button type="button" class="btn btn-primary" data-form-url="<?php echo htmlspecialchars($url); ?>/pay" data-form-title="Pay Supplier" data-form-size="modal-lg"><i class="pi pi-check me-1"></i> Pay</button><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <?php $document = $bill; require dirname(__DIR__, 2) . '/erp-core/admin/_reversed.php'; ?>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head">
      <span><?php echo date('M j, Y', (int) strtotime($bill['bill_date'])); ?><?php echo $isCredit ? '' : ', due ' . date('M j, Y', (int) strtotime($bill['due_on'])); ?></span>
      <?php if ($isDraft): ?><span class="vtx-tag warning">Draft</span>
      <?php elseif ($bill['status'] === 'posted'): ?><span class="vtx-tag <?php echo $isOpen ? 'warning' : 'success'; ?>"><?php echo $isOpen ? 'Open: ' . htmlspecialchars(Money::withSymbol($open)) : 'Settled'; ?></span><?php endif; ?>
    </div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Description</th><th>Booked to</th><th class="erp-num">Quantity</th><th class="erp-num">Price</th><th class="erp-num">Discount</th><th>Tax</th><th class="erp-num">Amount</th></tr></thead>
        <tbody>
          <?php foreach ($lines as $line): ?>
          <tr>
            <td class="cell-primary"><?php echo htmlspecialchars($line['description']); ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($line['is_stock'] ? "Goods, {$line['product_code']}" : "{$line['account_code']} {$line['account_name']}"); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(trim(Money::plain($line['quantity']) . " {$line['unit']}")); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($line['unit_price'])); ?></td>
            <td class="erp-num"><?php echo Money::isZero($line['discount']) ? '' : htmlspecialchars(Money::plain($line['discount'])) . '%'; ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($line['tax_name'] ?? ''); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($line['net'])); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <?php $span = 6; require dirname(__DIR__, 2) . '/erp-core/admin/_totals.php'; ?>
      </table>
    </div>
    <?php if ($bill['note'] !== ''): ?><div class="vtx-panel-body cell-muted"><?php echo nl2br(htmlspecialchars($bill['note'])); ?></div><?php endif; ?>
  </div>

  <?php if ($payments !== []): ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><span>Payments</span></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Date</th><th>Number</th><th class="erp-num">Amount</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($payments as $row): ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($row['payment_date'])); ?></td>
            <td class="cell-primary erp-nowrap"><a href="<?php echo htmlspecialchars("{$base}/payments/{$row['id']}"); ?>"><?php echo htmlspecialchars($row['number']); ?></a></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['amount'])); ?></td>
            <td><span class="vtx-tag <?php echo $row['status'] === 'posted' ? 'success' : ''; ?>"><?php echo ucfirst($row['status']); ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>
