<?php $kind = $document['kind']; $isNewCount = $kind === 'count' && !isset($document['id']); ?>
<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3 mb-3">
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="sd-date">Date <span class="text-danger">*</span></label>
      <input class="form-control" type="date" id="sd-date" name="date" value="<?php echo htmlspecialchars($document['document_date']); ?>" required>
    </div>
    <?php foreach (['warehouse_id' => $kind === 'transfer' ? 'From' : 'Warehouse'] + ($kind === 'transfer' ? ['to_warehouse_id' => 'To'] : []) as $field => $label): ?>
    <div class="vtx-field col-md-<?php echo $kind === 'transfer' ? 3 : 4; ?>">
      <label class="vtx-label" for="sd-<?php echo $field; ?>"><?php echo $label; ?></label>
      <select class="form-select" id="sd-<?php echo $field; ?>" name="<?php echo $field; ?>" data-vtx-select>
        <?php foreach ($warehouses as $warehouse): ?><option value="<?php echo htmlspecialchars($warehouse['id']); ?>" <?php echo $warehouse['id'] === ($document[$field] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars($warehouse['name']); ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php endforeach; ?>
    <?php if ($accounts !== []): ?>
    <div class="vtx-field col-md-5">
      <label class="vtx-label" for="sd-account"><?php echo $kind === 'receipt' ? 'Where it comes from' : 'What it is used for'; ?> <span class="text-danger">*</span></label>
      <select class="form-select" id="sd-account" name="account_id" data-vtx-select data-searchable data-placeholder="Choose an account">
        <option value=""></option>
        <?php foreach ($accounts as $account): ?><option value="<?php echo htmlspecialchars($account['id']); ?>" <?php echo $account['id'] === ($document['account_id'] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars("{$account['code']} {$account['name']}"); ?></option><?php endforeach; ?>
      </select>
      <div class="vtx-help"><?php echo $kind === 'receipt' ? 'For opening stock, choose an equity account.' : 'For example, an expense account for own use or damage.'; ?></div>
    </div>
    <?php endif; ?>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="sd-note">Note</label>
      <input class="form-control" type="text" id="sd-note" name="note" maxlength="200" value="<?php echo htmlspecialchars($document['note'] ?? ''); ?>">
    </div>
  </div>
  <?php if ($isNewCount): ?>
  <input type="hidden" name="fill" value="1">
  <?php if ($categories !== []): ?>
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="sd-category">Category</label>
    <select class="form-select" id="sd-category" name="category_id" data-vtx-select>
      <option value="">Everything in the warehouse</option>
      <?php foreach ($categories as $category): ?><option value="<?php echo htmlspecialchars($category['id']); ?>"><?php echo htmlspecialchars($category['name']); ?></option><?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>
  <p class="vtx-help">Lists every product that should be there. You enter the counted quantities next, and can add products that were not expected.</p>
  <?php else: ?>
  <div data-vtx-lines data-min="1">
    <div class="vtx-table-wrap">
      <table class="vtx-table erp-lines">
        <thead><tr><th>Product</th><th class="erp-num"><?php echo $kind === 'count' ? 'Counted' : 'Quantity'; ?></th><?php if ($kind === 'receipt'): ?><th class="erp-num">Cost per unit</th><?php endif; ?><th>Note</th><th></th></tr></thead>
        <tbody data-lines-body>
          <?php foreach ($lines as $line) { require __DIR__ . '/_document_line.php'; } ?>
        </tbody>
        <tfoot><tr><td colspan="<?php echo $kind === 'receipt' ? 5 : 4; ?>"><button type="button" class="btn btn-sm btn-outline-secondary" data-line-add><i class="pi pi-plus me-1"></i> Add product</button></td></tr></tfoot>
      </table>
    </div>
    <template data-line-template><?php $line = []; require __DIR__ . '/_document_line.php'; ?></template>
  </div>
  <?php if ($kind === 'receipt'): ?><p class="vtx-help">Without a cost, goods come in at the average cost so far, or at the purchase price if there is none.</p><?php endif; ?>
  <?php endif; ?>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm"><?php echo $isNewCount ? 'Start Count' : 'Save Draft'; ?></button>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
