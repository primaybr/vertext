<tr data-line>
  <td class="erp-line-wide">
    <select class="form-select" name="account_id[]" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/accounting/accounts/search" data-placeholder="Account" aria-label="Account">
      <?php if (!empty($line['account_id'])): ?><option value="<?php echo htmlspecialchars($line['account_id']); ?>" selected><?php echo htmlspecialchars("{$line['account_code']} {$line['account_name']}"); ?></option><?php endif; ?>
    </select>
  </td>
  <td class="erp-line-wide">
    <?php if ($canSearchContacts): ?>
    <select class="form-select" name="contact_id[]" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/contacts/search" data-placeholder="Contact" aria-label="Contact">
      <option value="<?php echo htmlspecialchars($line['contact_id'] ?? ''); ?>" selected><?php echo htmlspecialchars($line['contact_name'] ?? '- None -'); ?></option>
    </select>
    <?php else: ?>
    <input type="hidden" name="contact_id[]" value="<?php echo htmlspecialchars($line['contact_id'] ?? ''); ?>"><?php echo htmlspecialchars($line['contact_name'] ?? ''); ?>
    <?php endif; ?>
  </td>
  <td><input class="form-control" type="text" name="note[]" maxlength="255" value="<?php echo htmlspecialchars($line['description'] ?? ''); ?>" aria-label="Description"></td>
  <td><input class="form-control" type="date" name="due_on[]" value="<?php echo htmlspecialchars($line['due_on'] ?? ''); ?>" aria-label="Due"></td>
  <?php foreach (['debit', 'credit'] as $side): $amount = $line[$side] ?? '0'; ?>
  <td><input class="form-control erp-num" type="text" inputmode="decimal" name="<?php echo $side; ?>[]" data-line-field="<?php echo $side; ?>" aria-label="<?php echo ucfirst($side); ?>"
             value="<?php echo \App\Modules\ErpCore\Money::isZero($amount) ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::plain($amount)); ?>"></td>
  <?php endforeach; ?>
  <td><button type="button" class="vtx-icon-btn danger" title="Remove line" data-line-remove><i class="pi pi-times"></i></button></td>
</tr>
