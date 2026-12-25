<form method="POST" action="{{baseUrl}}/admin/erp/contacts/lead-sources" data-crud-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <p>Messages from these forms become leads. Somebody who is already a contact gets the message as an activity.</p>
  <?php if (!$hasContact && empty($forms)): ?>
  <div class="vtx-alert vtx-alert-info">This site has no forms. Install the Contact or Forms module first.</div>
  <?php endif; ?>
  <?php if ($hasContact): ?>
  <div class="vtx-field-check">
    <input type="checkbox" class="form-check-input" id="ls-contact" name="contact" value="1" <?php echo $sources['contact'] ? 'checked' : ''; ?>>
    <label for="ls-contact">Contact page</label>
  </div>
  <?php endif; ?>
  <?php foreach ($forms as $form): $id = htmlspecialchars($form['id']); ?>
  <div class="vtx-field-check">
    <input type="checkbox" class="form-check-input" id="ls-<?php echo $id; ?>" name="forms[]" value="<?php echo $id; ?>" <?php echo in_array($form['id'], $sources['forms'], true) ? 'checked' : ''; ?>>
    <label for="ls-<?php echo $id; ?>">Form: <?php echo htmlspecialchars($form['name']); ?></label>
  </div>
  <?php endforeach; ?>
  <p class="vtx-help">A form needs a field for the email address or phone number.</p>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
