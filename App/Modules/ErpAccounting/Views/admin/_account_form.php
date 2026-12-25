<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3">
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="aa-code">Code <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="aa-code" name="code" maxlength="20" value="<?php echo htmlspecialchars($account['code'] ?? ''); ?>" required autofocus>
    </div>
    <div class="vtx-field col-md-8">
      <label class="vtx-label" for="aa-name">Name <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="aa-name" name="name" maxlength="120" value="<?php echo htmlspecialchars($account['name'] ?? ''); ?>" required>
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="aa-category">Category</label>
      <select class="form-select" id="aa-category" name="category" data-vtx-select>
        <?php foreach (\App\Modules\ErpAccounting\Accounts::CATEGORIES as $key => [$label]): ?>
        <option value="<?php echo $key; ?>" <?php echo $key === ($account['category'] ?? '') ? 'selected' : ''; ?>><?php echo $label; ?></option>
        <?php endforeach; ?>
      </select>
      <div class="vtx-help">Decides where the account appears on the reports.</div>
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="aa-desc">Description</label>
      <input class="form-control" type="text" id="aa-desc" name="description" maxlength="255" value="<?php echo htmlspecialchars($account['description'] ?? ''); ?>">
    </div>
  </div>
  <?php if (isset($account['id'])): ?>
  <div class="vtx-field-check">
    <input type="checkbox" class="form-check-input" id="aa-active" name="is_active" value="1" <?php echo $account['is_active'] ? 'checked' : ''; ?>>
    <label for="aa-active">Can be used for new entries</label>
  </div>
  <?php endif; ?>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
