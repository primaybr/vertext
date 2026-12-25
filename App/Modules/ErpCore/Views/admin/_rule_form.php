<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <?php $minimum = $rule['min_amount'] ?? null; ?>
  <p><strong><?php echo htmlspecialchars($label); ?></strong></p>
  <?php if (!$always): ?>
  <div class="vtx-field-check mb-3">
    <input type="checkbox" class="form-check-input" id="rule-required" name="required" value="1" <?php echo $minimum !== null ? 'checked' : ''; ?>>
    <label for="rule-required">Needs approval</label>
  </div>
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="rule-min">From amount</label>
    <input class="form-control" type="text" id="rule-min" name="min_amount" inputmode="decimal" value="<?php echo $minimum === null ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::plain($minimum)); ?>">
    <div class="vtx-help">Leave empty to approve every document.</div>
  </div>
  <?php endif; ?>
  <div class="vtx-field-check">
    <input type="checkbox" class="form-check-input" id="rule-self" name="allow_self" value="1" <?php echo !empty($rule['allow_self']) ? 'checked' : ''; ?>>
    <label for="rule-self">People may approve their own documents</label>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
