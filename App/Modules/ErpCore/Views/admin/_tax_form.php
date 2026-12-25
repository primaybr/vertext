<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3 mb-3">
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="tax-code">Code <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="tax-code" name="code" maxlength="20" value="<?php echo htmlspecialchars($tax['code'] ?? ''); ?>" required autofocus>
    </div>
    <div class="vtx-field col-md-8">
      <label class="vtx-label" for="tax-name">Name <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="tax-name" name="name" maxlength="100" value="<?php echo htmlspecialchars($tax['name'] ?? ''); ?>" required>
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="tax-desc">Description</label>
      <input class="form-control" type="text" id="tax-desc" name="description" maxlength="255" value="<?php echo htmlspecialchars($tax['description'] ?? ''); ?>">
    </div>
  </div>
  <?php if ($tax === null) { require __DIR__ . '/_rate_fields.php'; } ?>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
