<?php use App\Modules\ErpAccounting\Accounts; ?>
<form method="POST" action="{{baseUrl}}/admin/erp/accounting/accounts/defaults" data-crud-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <p>Documents such as invoices and goods receipts are booked to these accounts.</p>
  <div class="row g-3">
    <?php foreach (Accounts::ROLES as $role => [$label, $wanted]): $isControl = in_array($wanted, Accounts::CONTROL, true); ?>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="ro-<?php echo $role; ?>"><?php echo $label; ?></label>
      <select class="form-select" id="ro-<?php echo $role; ?>" name="<?php echo $role; ?>" data-vtx-select data-searchable>
        <option value="">- None -</option>
        <?php foreach ($accounts as $account): if ($isControl ? $account['category'] !== $wanted : (in_array($account['category'], Accounts::CONTROL, true) || Accounts::type($account['category']) !== $wanted)) { continue; } ?>
        <option value="<?php echo htmlspecialchars($account['id']); ?>" <?php echo $account['id'] === ($chosen[$role] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars("{$account['code']} {$account['name']}"); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
