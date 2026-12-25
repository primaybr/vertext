<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3 mb-3">
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="so-customer">Customer <span class="text-danger">*</span></label>
      <select class="form-select" id="so-customer" name="customer_id" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/contacts/search?role=customer" data-placeholder="Choose a customer">
        <?php if (isset($order['customer_id'])): ?><option value="<?php echo htmlspecialchars($order['customer_id']); ?>" selected><?php echo htmlspecialchars($order['customer']); ?></option><?php endif; ?>
      </select>
    </div>
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="so-date">Date <span class="text-danger">*</span></label>
      <input class="form-control" type="date" id="so-date" name="date" value="<?php echo htmlspecialchars($order['order_date']); ?>" required>
    </div>
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="so-expected">Delivery on</label>
      <input class="form-control" type="date" id="so-expected" name="expected_on" value="<?php echo htmlspecialchars($order['expected_on'] ?? ''); ?>">
    </div>
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="so-valid">Quote valid until</label>
      <input class="form-control" type="date" id="so-valid" name="valid_until" value="<?php echo htmlspecialchars($order['valid_until'] ?? ''); ?>">
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="so-warehouse">Deliver from</label>
      <select class="form-select" id="so-warehouse" name="warehouse_id" data-vtx-select>
        <?php foreach ($warehouses as $warehouse): ?><option value="<?php echo htmlspecialchars($warehouse['id']); ?>" <?php echo $warehouse['id'] === ($order['warehouse_id'] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars($warehouse['name']); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="vtx-field col-md-5">
      <label class="vtx-label" for="so-reference">Customer's reference</label>
      <input class="form-control" type="text" id="so-reference" name="reference" maxlength="100" value="<?php echo htmlspecialchars($order['reference'] ?? ''); ?>" placeholder="For example, their purchase order number">
    </div>
  </div>
  <?php $isLinkable = false; $accountHint = 'Sales account (optional)'; require dirname(__DIR__, 2) . '/erp-inventory/admin/_lines.php'; ?>
  <div class="vtx-field">
    <label class="vtx-label" for="so-note">Note for the customer</label>
    <textarea class="form-control" id="so-note" name="note" rows="2" maxlength="1000"><?php echo htmlspecialchars($order['note'] ?? ''); ?></textarea>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save Draft</button>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
