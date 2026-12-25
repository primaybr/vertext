<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3">
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="wh-code">Code <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="wh-code" name="code" maxlength="20" value="<?php echo htmlspecialchars($warehouse['code'] ?? ''); ?>" required autofocus>
    </div>
    <div class="vtx-field col-md-8">
      <label class="vtx-label" for="wh-name">Name <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="wh-name" name="name" maxlength="100" value="<?php echo htmlspecialchars($warehouse['name'] ?? ''); ?>" required>
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="wh-address">Address</label>
      <input class="form-control" type="text" id="wh-address" name="address" maxlength="255" value="<?php echo htmlspecialchars($warehouse['address'] ?? ''); ?>">
    </div>
    <div class="vtx-field-check col-12">
      <input type="checkbox" class="form-check-input" id="wh-active" name="is_active" value="1" <?php echo $warehouse === null || $warehouse['is_active'] ? 'checked' : ''; ?>>
      <label for="wh-active">Active: can be used in new documents</label>
    </div>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
