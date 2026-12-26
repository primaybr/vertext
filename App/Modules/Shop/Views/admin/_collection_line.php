<tr data-line>
  <td>
    <select class="form-select" name="item_id[]" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/shop/listings/search" data-placeholder="Choose a product" aria-label="Product">
      <option value="<?php echo htmlspecialchars($product['id'] ?? ''); ?>" selected><?php echo htmlspecialchars($product['name'] ?? '- Choose -'); ?></option>
    </select>
  </td>
  <td class="shop-line-end"><button type="button" class="vtx-icon-btn danger" title="Remove product" data-line-remove><i class="pi pi-times"></i></button></td>
</tr>
