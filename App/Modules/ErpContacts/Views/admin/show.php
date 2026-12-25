<?php
$manage = \App\CMS\Auth::can('erp.contacts.manage');
$base   = $baseUrl . '/admin/erp/contacts/' . $contact['id'];
$facts  = array_filter([
    'Contact person' => $contact['contact_person'], 'Phone' => $contact['phone'], 'Tax number' => $contact['tax_number'],
    'Country' => $contact['country'], 'Your reference' => $contact['reference'],
    'Payment due' => (int) $contact['payment_terms_days'] === 0 ? 'At once' : $contact['payment_terms_days'] . ' days',
    'Credit limit' => $contact['credit_limit'] === null ? 'None' : \App\Modules\ErpCore\Money::withSymbol($contact['credit_limit']),
    'Added' => date('M j, Y', (int) strtotime($contact['created_at'])) . (['import' => ' by import', 'form' => ' from a form', 'contact' => ' from the contact form', 'api' => ' through the API'][$contact['source']] ?? ''),
], static fn(string $value): bool => $value !== '');
?>
<div class="vtx-page-head" id="erp-contact-head" data-ajax-refreshable>
  <div>
    <h1 class="vtx-page-title"><i class="pi <?php echo $contact['kind'] === 'person' ? 'pi-user' : 'pi-building'; ?> me-2 text-primary"></i><?php echo htmlspecialchars($contact['name']); ?></h1>
    <p class="vtx-page-desc"><span class="me-2"><?php echo htmlspecialchars($contact['code']); ?></span>
      <?php foreach (['customer' => 'success', 'supplier' => 'info', 'lead' => 'warning'] as $key => $color): if ($contact["is_{$key}"]): ?>
      <span class="vtx-tag me-2 <?php echo $color; ?>"><?php echo ucfirst($key); ?></span>
      <?php endif; endforeach; ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/contacts">All Contacts</a>
    <?php if ($manage): ?>
    <?php if ($contact['is_lead']): foreach (['customer', 'supplier'] as $role): ?>
    <form id="convert-<?php echo $role; ?>" method="POST" action="<?php echo htmlspecialchars($base); ?>/convert" hidden>
      <input type="hidden" name="csrf_token" value="{{csrf_token}}">
      <input type="hidden" name="role" value="<?php echo $role; ?>">
    </form>
    <button type="button" class="btn btn-outline-secondary" data-confirm-form="convert-<?php echo $role; ?>" data-confirm-title="Make <?php echo $role; ?>"
            data-confirm-message="This contact stops being a lead and becomes a <?php echo $role; ?>." data-confirm-label="Make <?php echo $role; ?>"
            data-confirm-class="btn-primary" data-confirm-ajax="true" data-confirm-action="refresh">Make <?php echo ucfirst($role); ?></button>
    <?php endforeach; endif; ?>
    <button type="button" class="btn btn-primary" data-form-url="<?php echo htmlspecialchars($base); ?>/form" data-form-title="Edit Contact"><i class="pi pi-edit me-1"></i> Edit</button>
    <?php endif; ?>
  </div>
</div>

<div class="vtx-panel mb-3" id="erp-contact-facts" data-ajax-refreshable>
  <div class="vtx-panel-body">
    <dl class="row g-3 mb-0">
      <?php if ($contact['email'] !== ''): ?>
      <div class="col-md-3"><dt class="vtx-label">Email</dt><dd><a href="mailto:<?php echo htmlspecialchars($contact['email']); ?>"><?php echo htmlspecialchars($contact['email']); ?></a></dd></div>
      <?php endif; ?>
      <?php if ($contact['website'] !== ''): ?>
      <div class="col-md-3"><dt class="vtx-label">Website</dt><dd><a href="<?php echo htmlspecialchars($contact['website']); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($contact['website']); ?></a></dd></div>
      <?php endif; ?>
      <?php foreach ($facts as $label => $value): ?>
      <div class="col-md-3"><dt class="vtx-label"><?php echo $label; ?></dt><dd><?php echo htmlspecialchars($value); ?></dd></div>
      <?php endforeach; ?>
      <?php if ($contact['notes'] !== ''): ?>
      <div class="col-12"><dt class="vtx-label">Notes</dt><dd><?php echo nl2br(htmlspecialchars($contact['notes'])); ?></dd></div>
      <?php endif; ?>
    </dl>
  </div>
</div>

<div class="vtx-panel mb-3" id="erp-contact-addresses" data-ajax-refreshable>
  <div class="vtx-panel-head">
    <h2 class="vtx-panel-title">Addresses</h2>
    <?php if ($manage): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($base); ?>/addresses/form" data-form-title="New Address"><i class="pi pi-plus me-1"></i> Add</button><?php endif; ?>
  </div>
  <?php if (empty($addresses)): ?>
  <div class="vtx-panel-body cell-muted">No addresses yet.</div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <tbody>
        <?php foreach ($addresses as $address): $id = htmlspecialchars($address['id']); ?>
        <tr>
          <td class="cell-primary"><?php echo htmlspecialchars($address['label'] ?: 'Address'); ?></td>
          <td><?php echo nl2br(htmlspecialchars($address['address'])); ?><div class="cell-muted"><?php echo htmlspecialchars(trim("{$address['city']} {$address['postal_code']} {$address['country']}")); ?></div></td>
          <td class="erp-nowrap">
            <?php foreach (\App\Modules\ErpContacts\Addresses::DEFAULTS as $flag => $label): if ($address[$flag]): ?><span class="vtx-tag me-2 gray"><?php echo $label; ?></span> <?php endif; endforeach; ?>
          </td>
          <td>
            <?php if ($manage): ?>
            <div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit address" data-form-url="<?php echo htmlspecialchars($base); ?>/addresses/<?php echo $id; ?>/form" data-form-title="Edit Address"><i class="pi pi-edit"></i></button>
              <form id="del-address-<?php echo $id; ?>" method="POST" action="<?php echo htmlspecialchars($base); ?>/addresses/<?php echo $id; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete address" data-confirm-form="del-address-<?php echo $id; ?>" data-confirm-title="Delete address"
                      data-confirm-message="Delete this address? Documents that were already issued keep it." data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="vtx-panel" id="erp-contact-activities" data-ajax-refreshable>
  <div class="vtx-panel-head">
    <h2 class="vtx-panel-title">Activities</h2>
    <?php if ($manage): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($base); ?>/activities/form" data-form-title="New Activity"><i class="pi pi-plus me-1"></i> Add</button><?php endif; ?>
  </div>
  <?php if (empty($activities)): ?>
  <div class="vtx-panel-body cell-muted">No activities yet.</div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <tbody>
        <?php foreach ($activities as $activity): $id = htmlspecialchars($activity['id']); $done = $activity['done_at'] !== null; ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($activity['created_at'])); ?></td>
          <td><span class="cell-primary"><?php echo htmlspecialchars($activity['subject']); ?></span>
            <div class="cell-muted"><?php echo \App\Modules\ErpContacts\Activities::TYPES[$activity['type']]; ?><?php echo $activity['assigned_name'] ? ', ' . htmlspecialchars($activity['assigned_name']) : ''; ?></div>
            <?php if ($activity['details'] !== ''): ?><div><?php echo nl2br(htmlspecialchars($activity['details'])); ?></div><?php endif; ?></td>
          <td class="erp-nowrap">
            <?php if ($done): ?><span class="vtx-tag success">Done</span>
            <?php elseif ($activity['due_on'] !== null): ?><span class="vtx-tag <?php echo $activity['due_on'] < date('Y-m-d') ? 'error' : 'info'; ?>">Due <?php echo date('M j, Y', (int) strtotime($activity['due_on'])); ?></span><?php endif; ?>
          </td>
          <td>
            <?php if ($manage): ?>
            <div class="cell-actions">
              <?php if ($done || $activity['due_on'] !== null): ?>
              <form id="toggle-<?php echo $id; ?>" method="POST" action="<?php echo htmlspecialchars($base); ?>/activities/<?php echo $id; ?>/<?php echo $done ? 'reopen' : 'done'; ?>" data-ajax-form data-ajax-panel="erp-contact-activities">
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo $done ? 'Reopen' : 'Done'; ?></button>
              </form>
              <?php endif; ?>
              <button type="button" class="vtx-icon-btn" title="Edit activity" data-form-url="<?php echo htmlspecialchars($base); ?>/activities/<?php echo $id; ?>/form" data-form-title="Edit Activity"><i class="pi pi-edit"></i></button>
              <form id="del-activity-<?php echo $id; ?>" method="POST" action="<?php echo htmlspecialchars($base); ?>/activities/<?php echo $id; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete activity" data-confirm-form="del-activity-<?php echo $id; ?>" data-confirm-title="Delete activity"
                      data-confirm-message="Delete this activity? This cannot be undone." data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
