<form method="POST" action="{{baseUrl}}/admin/erp/contacts/import" enctype="multipart/form-data" data-crud-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="im-file">CSV file <span class="text-danger">*</span></label>
    <input class="form-control" type="file" id="im-file" name="csv" accept=".csv,.txt,text/csv" required>
    <div class="vtx-help">The first row names the columns. Only <code>name</code> is required; the others are
      <?php foreach (array_diff($columns, ['name']) as $column): ?><code><?php echo $column; ?></code> <?php endforeach; ?></div>
  </div>
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="im-role">Rows without a role become</label>
    <select class="form-select" id="im-role" name="role" data-vtx-select>
      <option value="customer">Customers</option>
      <option value="supplier">Suppliers</option>
      <option value="lead">Leads</option>
    </select>
  </div>
  <p class="cell-muted">Contacts that are already there are skipped, by email, tax number, or name. If a row has a mistake, nothing is imported. At most <?php echo $maxRows; ?> contacts at a time.</p>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Import</button>
  </div>
</form>
