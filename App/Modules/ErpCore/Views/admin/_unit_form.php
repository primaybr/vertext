<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3">
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="unit-code">Code <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="unit-code" name="code" maxlength="20" value="<?php echo htmlspecialchars($unit['code'] ?? ''); ?>" required autofocus>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="unit-decimals">Decimals in quantities</label>
      <input class="form-control" type="number" id="unit-decimals" name="decimals" min="0" max="4" value="<?php echo (int) ($unit['decimals'] ?? 0); ?>" required>
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="unit-name">Name <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="unit-name" name="name" maxlength="100" value="<?php echo htmlspecialchars($unit['name'] ?? ''); ?>" required>
    </div>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
