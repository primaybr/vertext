<?php
$locked  = $company['currency_locked_at'] !== null;
$format  = ['.' => 'dot', ',' => 'comma', ' ' => 'space', '' => 'none'][$company['thousands_separator']] ?? 'comma';
$field   = static fn(string $name): string => htmlspecialchars((string) ($company[$name] ?? ''));
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-briefcase me-2 text-primary"></i>Company Profile</h1>
    <p class="vtx-page-desc">Printed on documents, and used to write amounts everywhere in the ERP.</p>
  </div>
</div>

<form method="POST" action="{{baseUrl}}/admin/erp/company" data-ajax-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Company</h2></div>
    <div class="vtx-panel-body">
      <div class="row g-3">
        <div class="vtx-field col-md-6">
          <label class="vtx-label" for="co-name">Name <span class="text-danger">*</span></label>
          <input class="form-control" type="text" id="co-name" name="legal_name" maxlength="200" value="<?php echo $field('legal_name'); ?>" required>
        </div>
        <div class="vtx-field col-md-6">
          <label class="vtx-label" for="co-tax">Tax number (NPWP in Indonesia)</label>
          <input class="form-control" type="text" id="co-tax" name="tax_number" maxlength="40" value="<?php echo $field('tax_number'); ?>">
        </div>
        <div class="vtx-field col-12">
          <label class="vtx-label" for="co-address">Address</label>
          <textarea class="form-control" id="co-address" name="address" rows="2" maxlength="1000"><?php echo $field('address'); ?></textarea>
        </div>
        <div class="vtx-field col-md-6">
          <label class="vtx-label" for="co-city">City</label>
          <input class="form-control" type="text" id="co-city" name="city" maxlength="100" value="<?php echo $field('city'); ?>">
        </div>
        <div class="vtx-field col-md-3">
          <label class="vtx-label" for="co-postal">Postal code</label>
          <input class="form-control" type="text" id="co-postal" name="postal_code" maxlength="20" value="<?php echo $field('postal_code'); ?>">
        </div>
        <div class="vtx-field col-md-3">
          <label class="vtx-label" for="co-country">Country code</label>
          <input class="form-control" type="text" id="co-country" name="country" maxlength="2" value="<?php echo $field('country'); ?>" placeholder="ID">
        </div>
        <div class="vtx-field col-md-6">
          <label class="vtx-label" for="co-phone">Phone</label>
          <input class="form-control" type="text" id="co-phone" name="phone" maxlength="50" value="<?php echo $field('phone'); ?>">
        </div>
        <div class="vtx-field col-md-6">
          <label class="vtx-label" for="co-email">Email</label>
          <input class="form-control" type="email" id="co-email" name="email" maxlength="180" value="<?php echo $field('email'); ?>">
        </div>
        <div class="vtx-field col-12">
          <label class="vtx-label" for="co-payment">How customers pay</label>
          <textarea class="form-control" id="co-payment" name="payment_details" rows="2" maxlength="500"><?php echo $field('payment_details'); ?></textarea>
          <div class="vtx-help">Printed on invoices. For example, the bank, account number, and account holder.</div>
        </div>
      </div>
    </div>
  </div>

  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Currency and fiscal year</h2></div>
    <div class="vtx-panel-body">
      <?php if ($locked): ?>
      <div class="vtx-alert vtx-alert-info mb-3">Amounts have been posted, so the currency and its decimals are fixed.</div>
      <?php endif; ?>
      <div class="row g-3">
        <div class="vtx-field col-md-3">
          <label class="vtx-label" for="co-currency">Currency code</label>
          <input class="form-control" type="text" id="co-currency" name="currency_code" maxlength="3" value="<?php echo $field('currency_code'); ?>" <?php echo $locked ? 'disabled' : 'required'; ?>>
        </div>
        <div class="vtx-field col-md-3">
          <label class="vtx-label" for="co-symbol">Symbol</label>
          <input class="form-control" type="text" id="co-symbol" name="currency_symbol" maxlength="8" value="<?php echo $field('currency_symbol'); ?>">
        </div>
        <div class="vtx-field col-md-3">
          <label class="vtx-label" for="co-decimals">Decimals</label>
          <input class="form-control" type="number" id="co-decimals" name="currency_decimals" min="0" max="4" value="<?php echo $field('currency_decimals'); ?>" <?php echo $locked ? 'disabled' : 'required'; ?>>
          <div class="vtx-help">Amounts are rounded to this.</div>
        </div>
        <div class="vtx-field col-md-3">
          <label class="vtx-label" for="co-format">Numbers look like</label>
          <select class="form-select" id="co-format" name="number_format" data-vtx-select>
            <?php foreach (['dot' => '1.234.567,89', 'comma' => '1,234,567.89', 'space' => '1 234 567,89', 'none' => '1234567.89'] as $key => $example): ?>
            <option value="<?php echo $key; ?>" <?php echo $key === $format ? 'selected' : ''; ?>><?php echo $example; ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="vtx-field col-md-6">
          <label class="vtx-label" for="co-month">Fiscal year starts in</label>
          <select class="form-select" id="co-month" name="fiscal_start_month" data-vtx-select <?php echo $hasPeriods ? 'disabled' : ''; ?>>
            <?php for ($month = 1; $month <= 12; $month++): ?>
            <option value="<?php echo $month; ?>" <?php echo $month === (int) $company['fiscal_start_month'] ? 'selected' : ''; ?>><?php echo date('F', mktime(0, 0, 0, $month, 1)); ?></option>
            <?php endfor; ?>
          </select>
          <?php if ($hasPeriods): ?><div class="vtx-help">Fixed, because accounting periods exist.</div><?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <button type="submit" class="btn btn-primary">Save</button>
</form>
