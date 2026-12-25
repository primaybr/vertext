<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3 mb-3">
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="po-supplier">Supplier <span class="text-danger">*</span></label>
      <select class="form-select" id="po-supplier" name="supplier_id" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/contacts/search?role=supplier" data-placeholder="Choose a supplier">
        <?php if (isset($order['supplier_id'])): ?><option value="<?php echo htmlspecialchars($order['supplier_id']); ?>" selected><?php echo htmlspecialchars($order['supplier']); ?></option><?php endif; ?>
      </select>
    </div>
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="po-date">Date <span class="text-danger">*</span></label>
      <input class="form-control" type="date" id="po-date" name="date" value="<?php echo htmlspecialchars($order['order_date']); ?>" required>
    </div>
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="po-expected">Expected on</label>
      <input class="form-control" type="date" id="po-expected" name="expected_on" value="<?php echo htmlspecialchars($order['expected_on'] ?? ''); ?>">
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="po-warehouse">Deliver to</label>
      <select class="form-select" id="po-warehouse" name="warehouse_id" data-vtx-select>
        <?php foreach ($warehouses as $warehouse): ?><option value="<?php echo htmlspecialchars($warehouse['id']); ?>" <?php echo $warehouse['id'] === ($order['warehouse_id'] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars($warehouse['name']); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="po-reference">Supplier's reference</label>
      <input class="form-control" type="text" id="po-reference" name="reference" maxlength="100" value="<?php echo htmlspecialchars($order['reference'] ?? ''); ?>" placeholder="For example, the number of their quote">
    </div>
  </div>
  <?php $isLinkable = false; $accountHint = 'Account, unless kept in stock'; require dirname(__DIR__, 2) . '/erp-inventory/admin/_lines.php'; ?>
  <div class="vtx-field">
    <label class="vtx-label" for="po-note">Note for the supplier</label>
    <textarea class="form-control" id="po-note" name="note" rows="2" maxlength="1000"><?php echo htmlspecialchars($order['note'] ?? ''); ?></textarea>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save Draft</button>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
