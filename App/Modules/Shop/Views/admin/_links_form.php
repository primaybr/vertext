<form method="POST" action="{{baseUrl}}/admin/shop/items/<?php echo htmlspecialchars($item['id']); ?>/links" data-crud-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <div data-vtx-lines data-min="1">
    <div class="vtx-table-wrap">
      <table class="vtx-table shop-lines">
        <thead><tr><th>Marketplace</th><?php if ($variants !== []): ?><th>Variant</th><?php endif; ?><th>Address</th><th>Price there</th><th></th></tr></thead>
        <tbody data-lines-body>
          <?php foreach ($links as $link) { require __DIR__ . '/_link_line.php'; } ?>
        </tbody>
      </table>
    </div>
    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-line-add><i class="pi pi-plus me-1"></i> Add link</button>
    <template data-line-template><?php $link = []; require __DIR__ . '/_link_line.php'; ?></template>
  </div>
  <p class="vtx-help">Copy the address of the product from the marketplace. A line without an address is left out.<?php if ($variants !== []): ?> A link for one variant goes before the link for all variants.<?php endif; ?> Leave the price empty when it is the same as in your shop.</p>
  <div class="d-flex justify-content-end gap-2 mt-3">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
