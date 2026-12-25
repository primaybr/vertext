<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <?php foreach (['debit' => $debits, 'credit' => $credits] as $name => $items): ?>
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="mt-<?php echo $name; ?>"><?php echo $name === 'debit' ? 'This item' : 'With this one'; ?></label>
    <select class="form-select" id="mt-<?php echo $name; ?>" name="<?php echo $name; ?>_id" data-vtx-select>
      <?php foreach ($items as $item): ?>
      <option value="<?php echo htmlspecialchars($item['id']); ?>"><?php echo htmlspecialchars("{$item['number']}, " . date('M j, Y', (int) strtotime($item['entry_date'])) . ", {$item['description']}: " . \App\Modules\ErpCore\Money::format(ltrim($item['open'], '-'))); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php endforeach; ?>
  <div class="vtx-field">
    <label class="vtx-label" for="mt-amount">Amount</label>
    <input class="form-control" type="text" inputmode="decimal" id="mt-amount" name="amount">
    <div class="vtx-help">Leave empty to match as much as possible.</div>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Match</button>
  </div>
</form>
