<?php $manage = \App\CMS\Auth::can('erp.contacts.manage'); $link = static fn(array $query): string => '?' . htmlspecialchars(http_build_query(array_filter($query, static fn($v): bool => $v !== '' && $v !== 1))); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-users me-2 text-primary"></i>Contacts</h1>
    <p class="vtx-page-desc">Customers, suppliers, and people who may become one.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (\App\CMS\Auth::can('erp.settings')): ?>
    <button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/contacts/lead-sources" data-form-title="Lead sources" data-form-size="modal-md"><i class="pi pi-inbox me-1"></i> Lead Sources</button>
    <?php endif; ?>
    <?php if (\App\CMS\Auth::can('erp.contacts.export')): ?>
    <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/contacts/export"><i class="pi pi-download me-1"></i> Export</a>
    <?php endif; ?>
    <?php if ($manage): ?>
    <button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/contacts/import" data-form-title="Import contacts"><i class="pi pi-upload me-1"></i> Import</button>
    <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/contacts/form<?php echo $role === '' ? '' : '?role=' . $role; ?>" data-form-title="New Contact"><i class="pi pi-plus me-1"></i> Add Contact</button>
    <?php endif; ?>
  </div>
</div>

<div class="vtx-panel mb-3">
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}/admin/erp/contacts" data-ajax-panel="erp-contacts" class="d-flex gap-2">
      <input type="hidden" name="role" value="<?php echo htmlspecialchars($role); ?>">
      <input class="form-control form-control-sm" type="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name, code, email, phone, or tax number" aria-label="Search contacts">
      <button type="submit" class="btn btn-outline-secondary btn-sm">Search</button>
    </form>
  </div>
</div>

<div class="vtx-panel" id="erp-contacts" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach ($roles as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/contacts<?php echo $link(['role' => $key]); ?>" class="vtx-filter-tab <?php echo (string) $key === $role ? 'active' : ''; ?>">
      <?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($contacts)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-users"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' ? 'No contacts yet' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Code</th><th>Name</th><th>Role</th><th>Email</th><th>Phone</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($contacts as $contact): $id = htmlspecialchars($contact['id']); ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($contact['code']); ?></td>
          <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/contacts/<?php echo $id; ?>"><?php echo htmlspecialchars($contact['name']); ?></a>
            <?php if ($contact['contact_person'] !== ''): ?><div class="cell-muted"><?php echo htmlspecialchars($contact['contact_person']); ?></div><?php endif; ?></td>
          <td class="erp-nowrap">
            <?php foreach (['customer' => 'success', 'supplier' => 'info', 'lead' => 'warning'] as $key => $color): if ($contact["is_{$key}"]): ?>
            <span class="vtx-tag me-2 <?php echo $color; ?>"><?php echo ucfirst($key); ?></span>
            <?php endif; endforeach; ?>
          </td>
          <td class="cell-muted"><?php echo htmlspecialchars($contact['email']); ?></td>
          <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($contact['phone']); ?></td>
          <td>
            <div class="cell-actions">
              <?php if ($manage): ?>
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/erp/contacts/<?php echo $id; ?>/form" data-form-title="Edit Contact"><i class="pi pi-edit"></i></button>
              <?php endif; ?>
              <?php if (\App\CMS\Auth::can('erp.contacts.delete')): ?>
              <form id="del-contact-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/erp/contacts/<?php echo $id; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-contact-<?php echo $id; ?>"
                      data-confirm-title="Delete contact" data-confirm-message="Move &quot;<?php echo htmlspecialchars($contact['name']); ?>&quot; to the trash?"
                      data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <div class="vtx-panel-foot d-flex align-items-center justify-content-between">
    <span>Page <?php echo $page; ?> of <?php echo $pages; ?>, <?php echo $total; ?> contacts</span>
    <span>
      <?php if ($page > 1): ?><a href="{{baseUrl}}/admin/erp/contacts<?php echo $link(['role' => $role, 'search' => $search, 'page' => $page - 1]); ?>" class="btn btn-sm btn-outline-secondary">Previous</a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="{{baseUrl}}/admin/erp/contacts<?php echo $link(['role' => $role, 'search' => $search, 'page' => $page + 1]); ?>" class="btn btn-sm btn-outline-secondary">Next</a><?php endif; ?>
    </span>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
