<?php
/* A line of an order or a bill. Needs $line, $accounts, $taxes, $isBill */
$number = static fn(string $field): string => ($line[$field] ?? null) === null || \App\Modules\ErpCore\Money::isZero($line[$field]) ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::plain($line[$field]));
$linked = $isBill && ($line['order_line_id'] ?? null) !== null;
$taxId  = $line === [] ? '' : ($line['tax_id'] ?? 'none');
?>
<tr data-line>
  <td class="erp-line-wide">
    <?php if ($isBill): ?><input type="hidden" name="order_line_id[]" value="<?php echo htmlspecialchars($line['order_line_id'] ?? ''); ?>"><?php endif; ?>
    <?php if ($linked): ?>
    <input type="hidden" name="product_id[]" value=""><input type="hidden" name="account_id[]" value="">
    <span class="vtx-tag">From the order</span> <?php echo htmlspecialchars($line['product_code'] ?? $line['account_name'] ?? ''); ?>
    <?php else: ?>
    <select class="form-select" name="product_id[]" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/inventory/products/search<?php echo $isBill ? '?type=service' : ''; ?>" data-placeholder="<?php echo $isBill ? 'Service (optional)' : 'Product or service'; ?>" aria-label="Product">
      <option value=""></option>
      <?php if (!empty($line['product_id'])): ?><option value="<?php echo htmlspecialchars($line['product_id']); ?>" selected><?php echo htmlspecialchars("{$line['description']} ({$line['product_code']})"); ?></option><?php endif; ?>
    </select>
    <?php endif; ?>
    <input class="form-control mt-1" type="text" name="line_text[]" maxlength="255" value="<?php echo htmlspecialchars($line['description'] ?? ''); ?>" placeholder="Description" aria-label="Description">
    <?php if (!$linked): ?>
    <div class="mt-1">
      <select class="form-select" name="account_id[]" data-vtx-select data-searchable data-placeholder="<?php echo $isBill ? 'Account' : 'Account, unless kept in stock'; ?>" aria-label="Account">
        <option value=""></option>
        <?php foreach ($accounts as $account): ?><option value="<?php echo htmlspecialchars($account['id']); ?>" <?php echo $account['id'] === ($line['account_id'] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars("{$account['code']} {$account['name']}"); ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
  </td>
  <td><input class="form-control erp-num" type="text" inputmode="decimal" name="quantity[]" data-line-field="quantity" value="<?php echo $number('quantity'); ?>" aria-label="Quantity"></td>
  <td><input class="form-control erp-num" type="text" inputmode="decimal" name="unit_price[]" data-line-field="unit_price" value="<?php echo $line === [] ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::plain($line['unit_price'])); ?>" aria-label="Price"></td>
  <td><input class="form-control erp-num" type="text" inputmode="decimal" name="discount[]" data-line-field="discount" value="<?php echo $number('discount'); ?>" aria-label="Discount in percent"></td>
  <td>
    <select class="form-select" name="tax_id[]" data-vtx-select aria-label="Tax">
      <option value="">As on the product</option>
      <option value="none" <?php echo $taxId === 'none' ? 'selected' : ''; ?>>No tax</option>
      <?php foreach ($taxes as $tax): ?><option value="<?php echo htmlspecialchars($tax['id']); ?>" <?php echo $tax['id'] === $taxId ? 'selected' : ''; ?>><?php echo htmlspecialchars($tax['name']); ?></option><?php endforeach; ?>
    </select>
  </td>
  <td class="erp-num" data-line-amount="net" data-amount-of="quantity,unit_price,discount"></td>
  <td><button type="button" class="vtx-icon-btn danger" title="Remove line" data-line-remove><i class="pi pi-times"></i></button></td>
</tr>
