<form method="POST" action="{{baseUrl}}/admin/catalog/import" enctype="multipart/form-data" data-crud-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="im-file">CSV file <span class="text-danger">*</span></label>
    <input class="form-control" type="file" id="im-file" name="csv" accept=".csv,.txt,text/csv" required>
    <div class="vtx-help">The first row names the columns. Only <code>name</code> is required; the others are
      <?php foreach (array_diff($columns, ['name']) as $column): ?><code><?php echo htmlspecialchars($column); ?></code> <?php endforeach; ?></div>
  </div>
  <p class="cell-muted">A row with the code of a product changes that product, and any other row adds one. For variants, give <code>group</code> the name they share, and write <code>options</code> like &quot;Size: M; Colour: Red&quot;.</p>
  <p class="cell-muted">Missing categories are added, with levels such as &quot;Clothing &gt; Shirts&quot;. If a row has a mistake, nothing is imported. At most <?php echo $maxRows; ?> products at a time. To see how a file looks, export your products first.</p>
  <div class="d-flex justify-content-end gap-2 mt-3">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Import</button>
  </div>
</form>
