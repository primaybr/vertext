<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token ?? ''); ?>">

  <div class="vtx-field mb-3">
    <label class="vtx-label" for="ak_name">Name <span class="text-danger">*</span></label>
    <input class="form-control" type="text" id="ak_name" name="name" maxlength="150"
           placeholder="e.g. Mobile app" required autofocus>
  </div>

  <div class="vtx-field mb-3">
    <span class="vtx-label">Scopes</span>
    <?php if (empty($scopes)): ?>
    <div class="vtx-hint">No enabled module offers endpoints that need a scope. The key can read published content.</div>
    <?php else: ?>
    <div class="vtx-hint">Every key can read published content. Tick only what this key also needs.</div>
    <div class="vtx-perm-grid">
      <?php foreach ($scopes as $scope => $label): ?>
      <label class="vtx-perm-item">
        <input type="checkbox" name="scopes[]" value="<?php echo htmlspecialchars($scope); ?>">
        <span><?php echo htmlspecialchars($label); ?> <code><?php echo htmlspecialchars($scope); ?></code></span>
      </label>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="d-flex justify-content-end gap-2">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Create Key</button>
  </div>
</form>
