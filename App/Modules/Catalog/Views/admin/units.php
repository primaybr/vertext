<?php $manage = \App\CMS\Auth::can('catalog.manage'); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-package me-2 text-primary"></i>Units</h1>
    <p class="vtx-page-desc">What quantities are counted in, and how finely.</p>
  </div>
  <?php if ($manage): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/catalog/units/form" data-form-title="New Unit" data-form-size="modal-md">
    <i class="pi pi-plus me-1"></i> Add Unit
  </button>
  <?php endif; ?>
</div>

<div class="vtx-panel" id="catalog-units" data-ajax-refreshable>
  <?php if (empty($units)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-package"></i></div>
    <div class="vtx-empty-title">No units yet</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Code</th><th>Name</th><th class="text-end">Decimals</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($units as $unit): $id = htmlspecialchars($unit['id']); ?>
        <tr>
          <td><code><?php echo htmlspecialchars($unit['code']); ?></code></td>
          <td class="cell-primary"><?php echo htmlspecialchars($unit['name']); ?></td>
          <td class="text-end"><?php echo (int) $unit['decimals']; ?></td>
          <td>
            <?php if ($manage): ?>
            <div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/catalog/units/<?php echo $id; ?>/form" data-form-title="Edit Unit" data-form-size="modal-md"><i class="pi pi-edit"></i></button>
              <form id="del-unit-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/catalog/units/<?php echo $id; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-unit-<?php echo $id; ?>"
                      data-confirm-title="Delete unit" data-confirm-message="Move &quot;<?php echo htmlspecialchars($unit['name']); ?>&quot; to the trash?"
                      data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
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
