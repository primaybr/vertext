<form method="POST" action="{{baseUrl}}/admin/erp/setup" data-crud-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="erp-name">Company name <span class="text-danger">*</span></label>
    <input class="form-control" type="text" id="erp-name" name="legal_name" maxlength="200" required autofocus>
  </div>
  <div class="row g-3">
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="erp-preset">Preset</label>
      <select class="form-select" id="erp-preset" name="preset" data-vtx-select>
        <?php foreach ($presets as $key => $label): ?>
        <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($label); ?></option>
        <?php endforeach; ?>
      </select>
      <div class="vtx-help">Indonesia sets rupiah and PPN. General starts with US dollars and no taxes.</div>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="erp-tax-number">Tax number</label>
      <input class="form-control" type="text" id="erp-tax-number" name="tax_number" maxlength="40">
      <div class="vtx-help">NPWP in Indonesia.</div>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="erp-fiscal-month">Fiscal year starts in</label>
      <select class="form-select" id="erp-fiscal-month" name="fiscal_start_month" data-vtx-select>
        <?php for ($month = 1; $month <= 12; $month++): ?>
        <option value="<?php echo $month; ?>"><?php echo date('F', mktime(0, 0, 0, $month, 1)); ?></option>
        <?php endfor; ?>
      </select>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="erp-fiscal-year">First fiscal year</label>
      <input class="form-control" type="number" id="erp-fiscal-year" name="fiscal_year" min="2000" max="2100" value="<?php echo date('Y'); ?>" required>
      <div class="vtx-help">The year in which it starts.</div>
    </div>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Set up</button>
  </div>
</form>
