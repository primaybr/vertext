<?php use App\Modules\ErpCore\Money; $isReturn = $kind === 'return'; ?>
<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <?php if ($lines === []): ?>
  <p><?php echo $isReturn ? 'Nothing was delivered that could come back.' : 'Everything on this order has been delivered.'; ?></p>
  <?php else: ?>
  <div class="row g-3 mb-3">
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="gr-date">Date <span class="text-danger">*</span></label>
      <input class="form-control" type="date" id="gr-date" name="date" value="<?php echo date('Y-m-d'); ?>" required>
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="gr-warehouse"><?php echo $isReturn ? 'Into' : 'From'; ?></label>
      <select class="form-select" id="gr-warehouse" name="warehouse_id" data-vtx-select>
        <?php foreach ($warehouses as $warehouse): ?><option value="<?php echo htmlspecialchars($warehouse['id']); ?>" <?php echo $warehouse['id'] === $order['warehouse_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($warehouse['name']); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="gr-reference">Reference</label>
      <input class="form-control" type="text" id="gr-reference" name="reference" maxlength="100" placeholder="For example, the tracking number">
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="gr-note">Note</label>
      <input class="form-control" type="text" id="gr-note" name="note" maxlength="255">
    </div>
  </div>
  <div class="vtx-table-wrap">
    <table class="vtx-table erp-lines">
      <thead><tr><th>Code</th><th>Product</th><th class="erp-num">In stock</th><th class="erp-num"><?php echo $isReturn ? 'Delivered' : 'Still to deliver'; ?></th><th class="erp-num"><?php echo $isReturn ? 'Came back' : 'Deliver now'; ?></th></tr></thead>
      <tbody>
        <?php foreach ($lines as $line): ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($line['product_code']); ?></td>
          <td class="cell-primary"><?php echo htmlspecialchars($line['description']); ?></td>
          <td class="erp-num <?php echo !$isReturn && Money::cmp($line['on_hand'], $line['most']) < 0 ? 'text-danger' : ''; ?>"><?php echo htmlspecialchars(Money::plain($line['on_hand'])); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::plain($line['most']) . " {$line['unit']}"); ?></td>
          <td><input type="hidden" name="order_line_id[]" value="<?php echo htmlspecialchars($line['id']); ?>">
            <input class="form-control erp-num" type="text" inputmode="decimal" name="quantity[]" value="<?php echo $isReturn ? '' : htmlspecialchars(Money::plain($line['most'])); ?>" aria-label="Quantity of <?php echo htmlspecialchars($line['description']); ?>"></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="vtx-help"><?php echo $isReturn ? 'The goods enter the stock at once, at what they cost when they left. Write a credit note for them afterwards.' : 'The goods leave the stock at once.'; ?></p>
  <?php endif; ?>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <?php if ($lines !== []): ?><button type="submit" class="btn btn-primary btn-sm"><?php echo $isReturn ? 'Take Back' : 'Deliver Goods'; ?></button><?php endif; ?>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
