<?php use App\Modules\ErpCore\Money; $base = $baseUrl . '/admin/erp/purchasing'; ?>
<div id="erp-purchase-payment" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-log-out me-2 text-primary"></i><?php echo htmlspecialchars($payment['number']); ?></h1>
      <p class="vtx-page-desc">Paid to <?php echo htmlspecialchars($payment['supplier']); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($base); ?>/payments">All Payments</a>
      <?php if ($journalUrl !== null): ?><a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($journalUrl); ?>">Open Journal</a><?php endif; ?>
      <?php if ($payment['status'] === 'posted' && \App\CMS\Auth::can('erp.purchasing.pay')): ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars("{$base}/payments/{$payment['id']}/reverse"); ?>" data-form-title="Reverse Payment" data-form-size="modal-md"><i class="pi pi-history me-1"></i> Reverse</button>
      <?php endif; ?>
    </div>
  </div>
  <?php $document = $payment; require dirname(__DIR__, 2) . '/erp-core/admin/_reversed.php'; ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><span><?php echo date('M j, Y', (int) strtotime($payment['payment_date'])); ?>, from <?php echo htmlspecialchars("{$payment['account_code']} {$payment['account']}" . ($payment['reference'] === '' ? '' : ", {$payment['reference']}")); ?></span></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Bill</th><th>Supplier's number</th><th>Due</th><th class="erp-num">Bill total</th><th class="erp-num">Paid</th></tr></thead>
        <tbody>
          <?php foreach ($bills as $bill): ?>
          <tr>
            <td class="cell-primary erp-nowrap"><a href="<?php echo htmlspecialchars("{$base}/bills/{$bill['id']}"); ?>"><?php echo htmlspecialchars($bill['number']); ?></a></td>
            <td class="cell-muted"><?php echo htmlspecialchars($bill['reference']); ?></td>
            <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($bill['due_on'])); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($bill['total'])); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($bill['paid'])); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr class="erp-total"><td colspan="4">Total</td><td class="erp-num"><?php echo htmlspecialchars(Money::withSymbol($payment['amount'])); ?></td></tr></tfoot>
      </table>
    </div>
  </div>
</div>
