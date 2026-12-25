<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3 mb-3">
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="jr-date">Date <span class="text-danger">*</span></label>
      <input class="form-control" type="date" id="jr-date" name="date" value="<?php echo htmlspecialchars($journal['entry_date']); ?>" required>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="jr-desc">Description <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="jr-desc" name="description" maxlength="255" value="<?php echo htmlspecialchars($journal['description'] ?? ''); ?>" required autofocus>
    </div>
    <div class="vtx-field col-md-3">
      <label class="vtx-label" for="jr-ref">Reference</label>
      <input class="form-control" type="text" id="jr-ref" name="reference" maxlength="100" value="<?php echo htmlspecialchars($journal['reference'] ?? ''); ?>">
    </div>
  </div>
  <div data-vtx-lines data-min="2" data-decimal="<?php echo htmlspecialchars($company['decimal_separator']); ?>" data-thousands="<?php echo htmlspecialchars($company['thousands_separator']); ?>" data-decimals="<?php echo (int) $company['currency_decimals']; ?>">
    <div class="vtx-table-wrap">
      <table class="vtx-table erp-lines">
        <thead><tr><th>Account</th><th>Contact</th><th>Description</th><th>Due</th><th class="erp-num">Debit</th><th class="erp-num">Credit</th><th></th></tr></thead>
        <tbody data-lines-body>
          <?php foreach ($lines as $line) { require __DIR__ . '/_journal_line.php'; } ?>
        </tbody>
        <tfoot><tr class="erp-total"><td colspan="3"><button type="button" class="btn btn-sm btn-outline-secondary" data-line-add><i class="pi pi-plus me-1"></i> Add line</button></td>
          <td class="text-danger erp-nowrap" data-line-difference="debit,credit"></td><td class="erp-num" data-line-total="debit"></td><td class="erp-num" data-line-total="credit"></td><td></td></tr></tfoot>
      </table>
    </div>
    <template data-line-template><?php $line = []; require __DIR__ . '/_journal_line.php'; ?></template>
  </div>
  <p class="vtx-help">Receivable and payable accounts need a contact on the line. Without a due date, the item is due on the date of the journal.</p>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save Draft</button>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
