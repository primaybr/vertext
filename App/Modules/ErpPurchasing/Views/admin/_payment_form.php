<?php use App\Modules\ErpCore\Money; ?>
<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <?php if ($bills === [] || $accounts === []): ?>
  <p><?php echo $bills === [] ? 'All bills of this supplier are paid.' : 'There is no cash or bank account yet. Add one under Accounting > Accounts.'; ?></p>
  <?php else: ?>
  <div class="row g-3 mb-3">
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="pm-date">Date <span class="text-danger">*</span></label>
      <input class="form-control" type="date" id="pm-date" name="date" value="<?php echo date('Y-m-d'); ?>" required>
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="pm-account">Paid from</label>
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
        <thead><tr><th>Bill</th><th>Supplier's number</th><th>Due</th><th class="erp-num">Open</th><th class="erp-num">Pay now</th></tr></thead>
        <tbody data-lines-body>
          <?php foreach ($bills as $bill): ?>
          <tr data-line>
            <td class="cell-primary erp-nowrap"><?php echo htmlspecialchars($bill['number']); ?></td>
            <td><?php echo htmlspecialchars($bill['reference']); ?></td>
            <td class="erp-nowrap <?php echo $bill['due_on'] < date('Y-m-d') ? 'text-danger' : 'cell-muted'; ?>"><?php echo date('M j, Y', (int) strtotime($bill['due_on'])); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($bill['open'])); ?></td>
            <td><input type="hidden" name="bill_id[]" value="<?php echo htmlspecialchars($bill['id']); ?>">
              <input class="form-control erp-num" type="text" inputmode="decimal" name="amount[]" data-line-field="amount" value="<?php echo $bill['id'] === $billId ? htmlspecialchars(Money::plain($bill['open'])) : ''; ?>" aria-label="Amount for <?php echo htmlspecialchars($bill['reference']); ?>"></td>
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
    <?php if ($bills !== [] && $accounts !== []): ?><button type="submit" class="btn btn-primary btn-sm">Pay</button><?php endif; ?>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
