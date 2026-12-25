<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <p><?php echo htmlspecialchars($text); ?></p>
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="er-date">Date <span class="text-danger">*</span></label>
    <input class="form-control" type="date" id="er-date" name="date" min="<?php echo htmlspecialchars($min); ?>" value="<?php echo max($min, date('Y-m-d')); ?>" required>
  </div>
  <div class="vtx-field">
    <label class="vtx-label" for="er-reason">Reason <span class="text-danger">*</span></label>
    <input class="form-control" type="text" id="er-reason" name="reason" maxlength="150" required autofocus>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Reverse</button>
  </div>
</form>
