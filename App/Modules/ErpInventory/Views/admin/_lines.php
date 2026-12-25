<?php /* Needs $lines, $company, $accounts, $taxes, $isLinkable: lines can come from an order; and $accountHint */ ?>
<div data-vtx-lines data-min="1" data-decimal="<?php echo htmlspecialchars($company['decimal_separator']); ?>" data-thousands="<?php echo htmlspecialchars($company['thousands_separator']); ?>" data-decimals="<?php echo (int) $company['currency_decimals']; ?>">
  <div class="vtx-table-wrap">
    <table class="vtx-table erp-lines">
      <thead><tr><th>What</th><th class="erp-num">Quantity</th><th class="erp-num">Price</th><th class="erp-num">Discount %</th><th>Tax</th><th class="erp-num">Amount</th><th></th></tr></thead>
      <tbody data-lines-body>
        <?php foreach ($lines as $line) { require __DIR__ . '/_line.php'; } ?>
      </tbody>
      <tfoot><tr class="erp-total"><td colspan="5"><button type="button" class="btn btn-sm btn-outline-secondary" data-line-add><i class="pi pi-plus me-1"></i> Add line</button></td><td class="erp-num" data-line-total="net"></td><td></td></tr></tfoot>
    </table>
  </div>
  <template data-line-template><?php $line = []; require __DIR__ . '/_line.php'; ?></template>
</div>
<p class="vtx-help">The amount is without tax. An empty price or tax is taken from the product.</p>
