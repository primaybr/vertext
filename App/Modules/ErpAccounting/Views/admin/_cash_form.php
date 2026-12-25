<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <?php
  $select = static function (string $name, string $label) use ($accounts): void { ?>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ca-<?php echo $name; ?>"><?php echo $label; ?></label>
      <select class="form-select" id="ca-<?php echo $name; ?>" name="<?php echo $name; ?>" data-vtx-select>
        <?php foreach ($accounts as $account): ?>
        <option value="<?php echo htmlspecialchars($account['id']); ?>"><?php echo htmlspecialchars("{$account['code']} {$account['name']}"); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php }; ?>
  <div class="row g-3">
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ca-date">Date <span class="text-danger">*</span></label>
      <input class="form-control" type="date" id="ca-date" name="date" value="<?php echo date('Y-m-d'); ?>" required>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ca-amount">Amount <span class="text-danger">*</span></label>
      <input class="form-control erp-num" type="text" inputmode="decimal" id="ca-amount" name="amount" required autofocus>
    </div>
    <?php if ($kind === 'transfer') { $select('from_id', 'From'); } ?>
    <?php $select('cash_id', ['in' => 'Received on', 'out' => 'Paid from', 'transfer' => 'To'][$kind]); ?>
    <?php if ($kind !== 'transfer'): ?>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ca-account">For <span class="text-danger">*</span></label>
      <select class="form-select" id="ca-account" name="account_id" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/accounting/accounts/search" data-placeholder="Choose an account"></select>
      <div class="vtx-help"><?php echo $kind === 'in' ? 'The receivables account when a customer pays an invoice.' : 'The payables account when you pay a supplier, or an expense.'; ?></div>
    </div>
    <?php if (\App\CMS\Auth::can('erp.contacts.view')): ?>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ca-contact"><?php echo $kind === 'in' ? 'Received from' : 'Paid to'; ?></label>
      <select class="form-select" id="ca-contact" name="contact_id" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/contacts/search" data-placeholder="Choose a contact"></select>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ca-ref">Reference</label>
      <input class="form-control" type="text" id="ca-ref" name="reference" maxlength="100">
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="ca-desc">Description <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="ca-desc" name="description" maxlength="255" value="<?php echo $kind === 'transfer' ? 'Transfer' : ''; ?>" required>
    </div>
  </div>
  <?php if ($kind !== 'transfer'): ?>
  <div class="vtx-field-check">
    <input type="checkbox" class="form-check-input" id="ca-match" name="match" value="1" checked>
    <label for="ca-match">Match with the oldest open items of this contact, if it is a receivable or payable</label>
  </div>
  <?php endif; ?>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Post</button>
  </div>
</form>
