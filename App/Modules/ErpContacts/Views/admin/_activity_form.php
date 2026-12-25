<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3">
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="ac-type">Kind</label>
      <select class="form-select" id="ac-type" name="type" data-vtx-select>
        <?php foreach (\App\Modules\ErpContacts\Activities::TYPES as $key => $label): ?>
        <option value="<?php echo $key; ?>" <?php echo $key === ($activity['type'] ?? 'note') ? 'selected' : ''; ?>><?php echo $label; ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="vtx-field col-md-8">
      <label class="vtx-label" for="ac-subject">Subject <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="ac-subject" name="subject" maxlength="200" value="<?php echo htmlspecialchars($activity['subject'] ?? ''); ?>" required autofocus>
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="ac-details">Details</label>
      <textarea class="form-control" id="ac-details" name="details" rows="4" maxlength="20000"><?php echo htmlspecialchars($activity['details'] ?? ''); ?></textarea>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ac-due">Due</label>
      <input class="form-control" type="date" id="ac-due" name="due_on" value="<?php echo htmlspecialchars($activity['due_on'] ?? ''); ?>">
      <div class="vtx-help">With a date it stays on the list until it is done.</div>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ac-who">Assigned to</label>
      <select class="form-select" id="ac-who" name="assigned_to" data-vtx-select data-searchable>
        <option value="">Nobody</option>
        <?php foreach ($people as $person): ?>
        <option value="<?php echo htmlspecialchars($person['id']); ?>" <?php echo $person['id'] === ($activity['assigned_to'] ?? null) ? 'selected' : ''; ?>><?php echo htmlspecialchars($person['name']); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
