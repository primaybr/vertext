<form method="POST" action="{{baseUrl}}/admin/erp/accounting/accounts/chart" data-crud-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <div class="vtx-field">
    <label class="vtx-label" for="ch-chart">Chart</label>
    <select class="form-select" id="ch-chart" name="chart" data-vtx-select>
      <?php foreach ($charts as $key => $label): ?>
      <option value="<?php echo htmlspecialchars($key); ?>" <?php echo $key === $suggested ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
      <?php endforeach; ?>
    </select>
    <div class="vtx-help">A starting point for a trading or service company. Have your accountant look at it before you post.</div>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Load</button>
  </div>
</form>
