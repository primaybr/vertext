<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <p class="cell-muted"><?php echo htmlspecialchars($tax['name']); ?>: a rate with the same start date is replaced.</p>
  <?php require __DIR__ . '/_rate_fields.php'; ?>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save Rate</button>
  </div>
</form>
