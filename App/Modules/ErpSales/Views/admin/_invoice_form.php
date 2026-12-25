<?php $isCredit = $invoice['kind'] === 'credit'; ?>
<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3 mb-3">
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="iv-customer">Customer <span class="text-danger">*</span></label>
      <?php if ($invoice['order_id'] !== null): ?>
      <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($invoice['order_id']); ?>">
      <input class="form-control" type="text" id="iv-customer" value="<?php echo htmlspecialchars("{$invoice['customer']}, order {$invoice['order_number']}"); ?>" readonly>
      <?php else: ?>
      <select class="form-select" id="iv-customer" name="customer_id" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/contacts/search?role=customer" data-placeholder="Choose a customer">
        <?php if (isset($invoice['customer_id'])): ?><option value="<?php echo htmlspecialchars($invoice['customer_id']); ?>" selected><?php echo htmlspecialchars($invoice['customer']); ?></option><?php endif; ?>
      </select>
      <?php endif; ?>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="iv-reference">Customer's reference</label>
      <input class="form-control" type="text" id="iv-reference" name="reference" maxlength="100" value="<?php echo htmlspecialchars($invoice['reference'] ?? ''); ?>">
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="iv-date">Date <span class="text-danger">*</span></label>
      <input class="form-control" type="date" id="iv-date" name="date" value="<?php echo htmlspecialchars($invoice['invoice_date']); ?>" required>
    </div>
    <?php if (!$isCredit): ?>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="iv-due">Due on</label>
      <input class="form-control" type="date" id="iv-due" name="due_on" value="<?php echo htmlspecialchars($invoice['due_on'] ?? ''); ?>">
      <div class="vtx-help">Empty: from the customer's payment terms.</div>
    </div>
    <?php endif; ?>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="iv-rounding">Rounding</label>
      <input class="form-control erp-num" type="text" inputmode="decimal" id="iv-rounding" name="rounding" value="<?php echo \App\Modules\ErpCore\Money::isZero($invoice['rounding'] ?? '0') ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::plain($invoice['rounding'])); ?>">
      <div class="vtx-help">Added to the total. Can be negative.</div>
    </div>
  </div>
  <?php $isLinkable = true; $accountHint = 'Sales account (optional)'; require dirname(__DIR__, 2) . '/erp-inventory/admin/_lines.php'; ?>
  <div class="vtx-field">
    <label class="vtx-label" for="iv-note">Note for the customer</label>
    <textarea class="form-control" id="iv-note" name="note" rows="2" maxlength="1000"><?php echo htmlspecialchars($invoice['note'] ?? ''); ?></textarea>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save Draft</button>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
