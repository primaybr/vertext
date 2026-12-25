<?php $number = static fn(string $field): string => ($line[$field] ?? null) === null ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::plain($line[$field])); ?>
<tr data-line>
  <td class="erp-line-wide">
    <?php if ($kind === 'count' && !empty($line['product_id'])): // a select per product would make long counts slow ?>
    <input type="hidden" name="product_id[]" value="<?php echo htmlspecialchars($line['product_id']); ?>"><?php echo htmlspecialchars("{$line['product_name']} ({$line['product_code']})"); ?>
    <?php else: ?>
    <select class="form-select" name="product_id[]" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/inventory/products/search?type=stock" data-placeholder="Product" aria-label="Product">
      <?php if (!empty($line['product_id'])): ?><option value="<?php echo htmlspecialchars($line['product_id']); ?>" selected><?php echo htmlspecialchars("{$line['product_name']} ({$line['product_code']})"); ?></option><?php endif; ?>
    </select>
    <?php endif; ?>
  </td>
  <td><input class="form-control erp-num" type="text" inputmode="decimal" name="quantity[]" value="<?php echo $number('quantity'); ?>" aria-label="Quantity"></td>
  <?php if ($kind === 'receipt'): ?><td><input class="form-control erp-num" type="text" inputmode="decimal" name="unit_cost[]" value="<?php echo $number('unit_cost'); ?>" aria-label="Cost per unit"></td><?php endif; ?>
  <td><input class="form-control" type="text" name="line_note[]" maxlength="255" value="<?php echo htmlspecialchars($line['note'] ?? ''); ?>" aria-label="Note"></td>
  <td><button type="button" class="vtx-icon-btn danger" title="Remove line" data-line-remove><i class="pi pi-times"></i></button></td>
</tr>
