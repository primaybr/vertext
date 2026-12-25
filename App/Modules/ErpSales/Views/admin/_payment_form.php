<?php use App\Modules\ErpCore\Money; ?>
<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <?php if ($invoices === [] || $accounts === []): ?>
  <p><?php echo $invoices === [] ? 'All invoices of this customer are paid.' : 'There is no cash or bank account yet. Add one under Accounting > Accounts.'; ?></p>
  <?php else: ?>
  <div class="row g-3 mb-3">
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="pm-date">Date <span class="text-danger">*</span></label>
      <input class="form-control" type="date" id="pm-date" name="date" value="<?php echo date('Y-m-d'); ?>" required>
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="pm-account">Received on</label>
      <select class="form-select" id="pm-account" name="account_id" data-vtx-select>
        <?php foreach ($accounts as $account): ?><option value="<?php echo htmlspecialchars($account['id']); ?>"><?php echo htmlspecialchars("{$account['code']} {$account['name']}"); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="pm-reference">Reference</label>
      <input class="form-control" type="text" id="pm-reference" name="reference" maxlength="100" placeholder="For example, the transfer number">
    </div>
  </div>
  <div data-vtx-lines data-min="0" data-decimal="<?php echo htmlspecialchars($company['decimal_separator']); ?>" data-thousands="<?php echo htmlspecialchars($company['thousands_separator']); ?>" data-decimals="<?php echo (int) $company['currency_decimals']; ?>">
    <div class="vtx-table-wrap">
      <table class="vtx-table erp-lines">
        <thead><tr><th>Invoice</th><th>Customer's reference</th><th>Due</th><th class="erp-num">Open</th><th class="erp-num">Received</th></tr></thead>
        <tbody data-lines-body>
          <?php foreach ($invoices as $invoice): ?>
          <tr data-line>
            <td class="cell-primary erp-nowrap"><?php echo htmlspecialchars($invoice['number']); ?></td>
            <td><?php echo htmlspecialchars($invoice['reference']); ?></td>
            <td class="erp-nowrap <?php echo $invoice['due_on'] < date('Y-m-d') ? 'text-danger' : 'cell-muted'; ?>"><?php echo date('M j, Y', (int) strtotime($invoice['due_on'])); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($invoice['open'])); ?></td>
            <td><input type="hidden" name="invoice_id[]" value="<?php echo htmlspecialchars($invoice['id']); ?>">
              <input class="form-control erp-num" type="text" inputmode="decimal" name="amount[]" data-line-field="amount" value="<?php echo $invoice['id'] === $invoiceId ? htmlspecialchars(Money::plain($invoice['open'])) : ''; ?>" aria-label="Amount for <?php echo htmlspecialchars($invoice['number']); ?>"></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr class="erp-total"><td colspan="4">Total</td><td class="erp-num" data-line-total="amount"></td></tr></tfoot>
      </table>
    </div>
    <template data-line-template><tr data-line></tr></template>
  </div>
  <?php endif; ?>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <?php if ($invoices !== [] && $accounts !== []): ?><button type="submit" class="btn btn-primary btn-sm">Enter Payment</button><?php endif; ?>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
