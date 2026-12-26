<form method="POST" action="{{baseUrl}}/admin/shop/collections/<?php echo htmlspecialchars($collection['id']); ?>/products" data-crud-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <div data-vtx-lines data-min="1">
    <table class="vtx-table shop-lines">
      <tbody data-lines-body>
        <?php foreach ($products as $product) { require __DIR__ . '/_collection_line.php'; } ?>
      </tbody>
    </table>
    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-line-add><i class="pi pi-plus me-1"></i> Add product</button>
    <template data-line-template><?php $product = []; require __DIR__ . '/_collection_line.php'; ?></template>
  </div>
  <p class="vtx-help">The shop shows them in this order.</p>
  <div class="d-flex justify-content-end gap-2 mt-3">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
