<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <?php $value = static fn(string $name): string => htmlspecialchars((string) ($contact[$name] ?? '')); $limit = $contact['credit_limit'] ?? null; ?>
  <div class="d-flex flex-wrap gap-3 mb-3">
    <?php foreach (['is_customer' => 'Customer', 'is_supplier' => 'Supplier', 'is_lead' => 'Lead'] as $flag => $label): ?>
    <div class="vtx-field-check">
      <input type="checkbox" class="form-check-input" id="ct-<?php echo $flag; ?>" name="<?php echo $flag; ?>" value="1" <?php echo !empty($contact[$flag]) ? 'checked' : ''; ?>>
      <label for="ct-<?php echo $flag; ?>"><?php echo $label; ?></label>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="row g-3">
    <div class="vtx-field col-md-8">
      <label class="vtx-label" for="ct-name">Name <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="ct-name" name="name" maxlength="200" value="<?php echo $value('name'); ?>" required autofocus>
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="ct-kind">Kind</label>
      <select class="form-select" id="ct-kind" name="kind" data-vtx-select>
        <option value="company">Company</option>
        <option value="person" <?php echo ($contact['kind'] ?? '') === 'person' ? 'selected' : ''; ?>>Person</option>
      </select>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ct-person">Contact person</label>
      <input class="form-control" type="text" id="ct-person" name="contact_person" maxlength="120" value="<?php echo $value('contact_person'); ?>">
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ct-email">Email</label>
      <input class="form-control" type="email" id="ct-email" name="email" maxlength="180" value="<?php echo $value('email'); ?>">
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ct-phone">Phone</label>
      <input class="form-control" type="text" id="ct-phone" name="phone" maxlength="50" value="<?php echo $value('phone'); ?>">
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ct-website">Website</label>
      <input class="form-control" type="text" id="ct-website" name="website" maxlength="255" value="<?php echo $value('website'); ?>">
    </div>
    <div class="vtx-field col-md-5">
      <label class="vtx-label" for="ct-tax">Tax number (NPWP in Indonesia)</label>
      <input class="form-control" type="text" id="ct-tax" name="tax_number" maxlength="40" value="<?php echo $value('tax_number'); ?>">
    </div>
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="ct-country">Country code</label>
      <input class="form-control" type="text" id="ct-country" name="country" maxlength="2" value="<?php echo $value('country'); ?>">
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="ct-ref">Your own reference</label>
      <input class="form-control" type="text" id="ct-ref" name="reference" maxlength="60" value="<?php echo $value('reference'); ?>">
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ct-terms">Payment due after, in days</label>
      <input class="form-control" type="number" id="ct-terms" name="payment_terms_days" min="0" max="365" value="<?php echo (int) ($contact['payment_terms_days'] ?? 0); ?>" required>
      <div class="vtx-help">0 means due at once.</div>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ct-limit">Credit limit</label>
      <input class="form-control" type="text" id="ct-limit" name="credit_limit" inputmode="decimal" value="<?php echo $limit === null ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::plain((string) $limit)); ?>">
      <div class="vtx-help">Leave empty for no limit.</div>
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="ct-notes">Notes</label>
      <textarea class="form-control" id="ct-notes" name="notes" rows="3" maxlength="5000"><?php echo $value('notes'); ?></textarea>
    </div>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
