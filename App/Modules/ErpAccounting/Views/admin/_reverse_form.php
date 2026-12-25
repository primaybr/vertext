<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <p>This posts the opposite of <?php echo htmlspecialchars($journal['number']); ?>. Payments and invoices it was matched with are open again.</p>
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="rv-date">Date <span class="text-danger">*</span></label>
    <input class="form-control" type="date" id="rv-date" name="date" min="<?php echo htmlspecialchars($journal['entry_date']); ?>" value="<?php echo htmlspecialchars($date); ?>" required>
  </div>
  <div class="vtx-field">
    <label class="vtx-label" for="rv-reason">Reason <span class="text-danger">*</span></label>
    <input class="form-control" type="text" id="rv-reason" name="reason" maxlength="150" required autofocus>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Reverse</button>
  </div>
</form>
