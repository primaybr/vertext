<?php $isCredit = $bill['kind'] === 'credit'; ?>
<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3 mb-3">
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="bl-supplier">Supplier <span class="text-danger">*</span></label>
      <?php if ($bill['order_id'] !== null): ?>
      <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($bill['order_id']); ?>">
      <input class="form-control" type="text" id="bl-supplier" value="<?php echo htmlspecialchars("{$bill['supplier']}, order {$bill['order_number']}"); ?>" readonly>
      <?php else: ?>
      <select class="form-select" id="bl-supplier" name="supplier_id" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/contacts/search?role=supplier" data-placeholder="Choose a supplier">
        <?php if (isset($bill['supplier_id'])): ?><option value="<?php echo htmlspecialchars($bill['supplier_id']); ?>" selected><?php echo htmlspecialchars($bill['supplier']); ?></option><?php endif; ?>
      </select>
      <?php endif; ?>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="bl-reference">Number on the supplier's document <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="bl-reference" name="reference" maxlength="100" value="<?php echo htmlspecialchars($bill['reference'] ?? ''); ?>" required>
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="bl-date">Date <span class="text-danger">*</span></label>
      <input class="form-control" type="date" id="bl-date" name="date" value="<?php echo htmlspecialchars($bill['bill_date']); ?>" required>
    </div>
    <?php if (!$isCredit): ?>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="bl-due">Due on</label>
      <input class="form-control" type="date" id="bl-due" name="due_on" value="<?php echo htmlspecialchars($bill['due_on'] ?? ''); ?>">
      <div class="vtx-help">Empty: from the supplier's payment terms.</div>
    </div>
    <?php endif; ?>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="bl-rounding">Rounding</label>
      <input class="form-control erp-num" type="text" inputmode="decimal" id="bl-rounding" name="rounding" value="<?php echo \App\Modules\ErpCore\Money::isZero($bill['rounding'] ?? '0') ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::plain($bill['rounding'])); ?>">
      <div class="vtx-help">Added to the total if theirs differs slightly. Can be negative.</div>
    </div>
  </div>
  <?php $isLinkable = true; $accountHint = 'Account'; require dirname(__DIR__, 2) . '/erp-inventory/admin/_lines.php'; ?>
  <div class="vtx-field">
    <label class="vtx-label" for="bl-note">Note</label>
    <textarea class="form-control" id="bl-note" name="note" rows="2" maxlength="1000"><?php echo htmlspecialchars($bill['note'] ?? ''); ?></textarea>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save Draft</button>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
