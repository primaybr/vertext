<form method="POST" action="{{baseUrl}}/admin/shop/links" enctype="multipart/form-data" data-crud-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="sl-file">CSV file <span class="text-danger">*</span></label>
    <input class="form-control" type="file" id="sl-file" name="csv" accept=".csv,.txt,text/csv" required>
    <div class="vtx-help">The first row names the columns: <code>code</code>, and any of <?php foreach ($columns as $column): ?><code><?php echo htmlspecialchars($column); ?></code> <?php endforeach; ?></div>
  </div>
  <p class="cell-muted">Each row has the code of a product or variant and its address on each marketplace. An empty cell removes the link, and marketplaces without a column stay as they are. If a row has a mistake, nothing is imported. At most <?php echo $maxRows; ?> rows at a time.</p>
  <p><a href="{{baseUrl}}/admin/shop/links/export"><i class="pi pi-download me-1"></i> Download all products with their current links</a> to fill in the addresses.</p>
  <div class="d-flex justify-content-end gap-2 mt-3">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Import</button>
  </div>
</form>
