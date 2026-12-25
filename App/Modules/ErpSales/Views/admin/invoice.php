<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpSales\Invoices;
$base     = $baseUrl . '/admin/erp/sales';
$url      = "{$base}/invoices/{$invoice['id']}";
$isCredit = $invoice['kind'] === 'credit';
$isDraft  = $invoice['status'] === 'draft';
$isOpen   = !Money::isZero($open);
$canWrite = Auth::can('erp.sales.invoices');
?>
<div id="erp-sales-invoice" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-file me-2 text-primary"></i><?php echo htmlspecialchars($invoice['number'] ?? 'Draft: ' . Invoices::KINDS[$invoice['kind']]); ?></h1>
      <p class="vtx-page-desc"><?php echo htmlspecialchars(Invoices::KINDS[$invoice['kind']] . " to {$invoice['customer']}"); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($base); ?>/invoices">All Invoices</a>
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($url); ?>/print" target="_blank" rel="noopener">Print</a>
      <?php if ($invoice['order_id'] !== null): ?><a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars("{$base}/orders/{$invoice['order_id']}"); ?>">Open Order</a><?php endif; ?>
      <?php if ($journalUrl !== null): ?><a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($journalUrl); ?>">Open Journal</a><?php endif; ?>
      <?php if ($isDraft && $canWrite): ?>
      <?php $stepUrl = "{$url}/delete"; $step = ['invoice-delete', 'Delete', 'pi-trash', 'btn-outline-secondary', 'Delete draft', 'Delete this draft? This cannot be undone.']; require dirname(__DIR__, 2) . '/erp-core/admin/_step.php'; ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/form" data-form-title="Edit Draft" data-form-size="modal-xl"><i class="pi pi-edit me-1"></i> Edit</button>
      <?php $stepUrl = "{$url}/post"; $step = ['invoice-post', 'Post', 'pi-check', 'btn-primary', 'Post document', 'Post this? It is booked, and can only be reversed afterwards.']; require dirname(__DIR__, 2) . '/erp-core/admin/_step.php'; ?>
      <?php endif; ?>
      <?php if ($invoice['status'] === 'posted'): ?>
      <?php if ($canWrite && Money::cmp($open, $invoice['total']) === 0): ?><button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/reverse" data-form-title="Reverse Document" data-form-size="modal-md"><i class="pi pi-history me-1"></i> Reverse</button><?php endif; ?>
      <?php if (!$isCredit && $isOpen && Auth::can('erp.sales.payments')): ?><button type="button" class="btn btn-primary" data-form-url="<?php echo htmlspecialchars($url); ?>/pay" data-form-title="Enter Payment" data-form-size="modal-lg"><i class="pi pi-check me-1"></i> Enter Payment</button><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <?php $document = $invoice; require dirname(__DIR__, 2) . '/erp-core/admin/_reversed.php'; ?>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head">
      <span><?php echo date('M j, Y', (int) strtotime($invoice['invoice_date'])); ?><?php echo $isCredit ? '' : ', due ' . date('M j, Y', (int) strtotime($invoice['due_on'])); ?><?php echo $invoice['reference'] === '' ? '' : ', their reference ' . htmlspecialchars($invoice['reference']); ?></span>
      <?php if ($isDraft): ?><span class="vtx-tag warning">Draft</span>
      <?php elseif ($invoice['status'] === 'posted'): ?><span class="vtx-tag <?php echo $isOpen ? 'warning' : 'success'; ?>"><?php echo $isOpen ? 'Open: ' . htmlspecialchars(Money::withSymbol($open)) : 'Settled'; ?></span><?php endif; ?>
    </div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Description</th><th>Booked to</th><th class="erp-num">Quantity</th><th class="erp-num">Price</th><th class="erp-num">Discount</th><th>Tax</th><th class="erp-num">Amount</th></tr></thead>
        <tbody>
          <?php foreach ($lines as $line): ?>
          <tr>
            <td class="cell-primary"><?php echo htmlspecialchars($line['description']); ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($line['account_code'] === null ? 'Sales' : "{$line['account_code']} {$line['account_name']}"); ?></td>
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
    <?php if ($invoice['note'] !== ''): ?><div class="vtx-panel-body cell-muted"><?php echo nl2br(htmlspecialchars($invoice['note'])); ?></div><?php endif; ?>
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
