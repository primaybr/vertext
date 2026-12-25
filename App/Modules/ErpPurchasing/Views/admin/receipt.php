<?php use App\Modules\ErpCore\Money; $base = $baseUrl . '/admin/erp/purchasing'; ?>
<div id="erp-purchase-receipt" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-package me-2 text-primary"></i><?php echo htmlspecialchars($receipt['number']); ?></h1>
      <p class="vtx-page-desc"><?php echo htmlspecialchars(\App\Modules\ErpPurchasing\Receipts::KINDS[$receipt['kind']] . ", {$receipt['supplier_name']}"); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars("{$base}/orders/{$receipt['order_id']}"); ?>">Open Order</a>
      <?php if ($journalUrl !== null): ?><a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($journalUrl); ?>">Open Journal</a><?php endif; ?>
      <?php if ($receipt['status'] === 'posted' && \App\CMS\Auth::can('erp.purchasing.receive')): ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars("{$base}/receipts/{$receipt['id']}/reverse"); ?>" data-form-title="Reverse Document" data-form-size="modal-md"><i class="pi pi-history me-1"></i> Reverse</button>
      <?php endif; ?>
    </div>
  </div>
  <?php $document = $receipt; require dirname(__DIR__, 2) . '/erp-core/admin/_reversed.php'; ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><span><?php echo date('M j, Y', (int) strtotime($receipt['receipt_date'])); ?>, <?php echo htmlspecialchars($receipt['warehouse'] . ", order {$receipt['order_number']}" . ($receipt['reference'] === '' ? '' : ", delivery note {$receipt['reference']}")); ?></span></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Code</th><th>Product</th><th class="erp-num">Quantity</th><th class="erp-num">Value on the order</th></tr></thead>
        <tbody>
          <?php foreach ($lines as $line): ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($line['code']); ?></td>
            <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/inventory/products/<?php echo htmlspecialchars($line['product_id']); ?>"><?php echo htmlspecialchars($line['description']); ?></a></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::plain($line['quantity']) . " {$line['unit']}"); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($line['value'])); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr class="erp-total"><td colspan="3">Total</td><td class="erp-num"><?php echo htmlspecialchars(Money::format(Money::add('0', ...array_column($lines, 'value')))); ?></td></tr></tfoot>
      </table>
    </div>
    <?php if ($receipt['note'] !== ''): ?><div class="vtx-panel-body cell-muted"><?php echo htmlspecialchars($receipt['note']); ?></div><?php endif; ?>
  </div>
</div>
