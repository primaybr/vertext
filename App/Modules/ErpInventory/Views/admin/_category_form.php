<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="vtx-field">
    <label class="vtx-label" for="pc-name">Name <span class="text-danger">*</span></label>
    <input class="form-control" type="text" id="pc-name" name="name" maxlength="100" value="<?php echo htmlspecialchars($category['name'] ?? ''); ?>" required autofocus>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
