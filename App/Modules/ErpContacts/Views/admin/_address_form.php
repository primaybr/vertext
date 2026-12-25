<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <?php $value = static fn(string $name): string => htmlspecialchars((string) ($address[$name] ?? '')); ?>
  <div class="row g-3">
    <div class="vtx-field col-12">
      <label class="vtx-label" for="ad-label">Label</label>
      <input class="form-control" type="text" id="ad-label" name="label" maxlength="60" value="<?php echo $value('label'); ?>" placeholder="Head office" autofocus>
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="ad-address">Address <span class="text-danger">*</span></label>
      <textarea class="form-control" id="ad-address" name="address" rows="3" maxlength="1000" required><?php echo $value('address'); ?></textarea>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ad-city">City</label>
      <input class="form-control" type="text" id="ad-city" name="city" maxlength="100" value="<?php echo $value('city'); ?>">
    </div>
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="ad-postal">Postal code</label>
      <input class="form-control" type="text" id="ad-postal" name="postal_code" maxlength="20" value="<?php echo $value('postal_code'); ?>">
    </div>
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="ad-country">Country code</label>
      <input class="form-control" type="text" id="ad-country" name="country" maxlength="2" value="<?php echo $value('country'); ?>">
    </div>
  </div>
  <?php foreach (['is_billing' => 'Use for invoices', 'is_shipping' => 'Use for deliveries'] as $flag => $label): ?>
  <div class="vtx-field-check">
    <input type="checkbox" class="form-check-input" id="ad-<?php echo $flag; ?>" name="<?php echo $flag; ?>" value="1" <?php echo !empty($address[$flag]) ? 'checked' : ''; ?>>
    <label for="ad-<?php echo $flag; ?>"><?php echo $label; ?></label>
  </div>
  <?php endforeach; ?>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
