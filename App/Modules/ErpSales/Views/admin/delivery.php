<?php use App\Modules\ErpCore\Money; $base = $baseUrl . '/admin/erp/sales'; ?>
<div id="erp-sales-delivery" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-send me-2 text-primary"></i><?php echo htmlspecialchars($delivery['number']); ?></h1>
      <p class="vtx-page-desc"><?php echo htmlspecialchars(\App\Modules\ErpSales\Deliveries::KINDS[$delivery['kind']] . ", {$delivery['customer_name']}"); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars("{$base}/orders/{$delivery['order_id']}"); ?>">Open Order</a>
      <a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars("{$base}/deliveries/{$delivery['id']}/print"); ?>" target="_blank" rel="noopener">Print</a>
      <?php if ($journalUrl !== null): ?><a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($journalUrl); ?>">Open Journal</a><?php endif; ?>
      <?php if ($delivery['status'] === 'posted' && \App\CMS\Auth::can('erp.sales.deliver')): ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars("{$base}/deliveries/{$delivery['id']}/reverse"); ?>" data-form-title="Reverse Document" data-form-size="modal-md"><i class="pi pi-history me-1"></i> Reverse</button>
      <?php endif; ?>
    </div>
  </div>
  <?php $document = $delivery; require dirname(__DIR__, 2) . '/erp-core/admin/_reversed.php'; ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><span><?php echo date('M j, Y', (int) strtotime($delivery['delivery_date'])); ?>, <?php echo htmlspecialchars($delivery['warehouse'] . ", order {$delivery['order_number']}" . ($delivery['reference'] === '' ? '' : ", reference {$delivery['reference']}")); ?></span></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Code</th><th>Product</th><th class="erp-num">Quantity</th><th class="erp-num">Cost</th></tr></thead>
        <tbody>
          <?php foreach ($lines as $line): ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($line['code']); ?></td>
            <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/inventory/products/<?php echo htmlspecialchars($line['product_id']); ?>"><?php echo htmlspecialchars($line['description']); ?></a></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::plain($line['quantity']) . " {$line['unit']}"); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($line['cost'])); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr class="erp-total"><td colspan="3">Total</td><td class="erp-num"><?php echo htmlspecialchars(Money::format(Money::add('0', ...array_column($lines, 'cost')))); ?></td></tr></tfoot>
      </table>
    </div>
    <?php if ($delivery['note'] !== ''): ?><div class="vtx-panel-body cell-muted"><?php echo htmlspecialchars($delivery['note']); ?></div><?php endif; ?>
  </div>
</div>
