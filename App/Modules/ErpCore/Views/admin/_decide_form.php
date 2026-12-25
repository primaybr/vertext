<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <p><strong><?php echo htmlspecialchars($approval['title']); ?></strong></p>
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="ap-decision">Decision</label>
    <select class="form-select" id="ap-decision" name="decision" data-vtx-select>
      <option value="">Choose</option>
      <option value="approve">Approve</option>
      <option value="reject">Reject</option>
    </select>
  </div>
  <div class="vtx-field">
    <label class="vtx-label" for="ap-note">Note</label>
    <textarea class="form-control" id="ap-note" name="note" rows="3" maxlength="1000"></textarea>
    <div class="vtx-help">Required when you reject.</div>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save Decision</button>
  </div>
</form>
