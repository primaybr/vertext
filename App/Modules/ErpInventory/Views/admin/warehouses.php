<?php $canWarehouses = \App\CMS\Auth::can('erp.inventory.warehouses'); $canProducts = \App\CMS\Auth::can('erp.inventory.products'); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-home me-2 text-primary"></i>Warehouses</h1>
    <p class="vtx-page-desc">Where goods are kept, and how products are grouped.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($canProducts): ?><button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/inventory/categories/form" data-form-title="New Category" data-form-size="modal-md"><i class="pi pi-plus me-1"></i> Add Category</button><?php endif; ?>
    <?php if ($canWarehouses): ?><button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/inventory/warehouses/form" data-form-title="New Warehouse" data-form-size="modal-md"><i class="pi pi-plus me-1"></i> Add Warehouse</button><?php endif; ?>
  </div>
</div>

<div id="erp-warehouses" data-ajax-refreshable>
  <?php foreach (['warehouses' => ['Warehouses', $warehouses, $canWarehouses, 'Warehouse'], 'categories' => ['Product categories', $categories, $canProducts, 'Category']] as $path => [$title, $rows, $canEdit, $one]): ?>
  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title"><?php echo $title; ?></h2></div>
    <?php if (empty($rows)): ?>
    <div class="vtx-panel-body cell-muted">None yet.</div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <tbody>
          <?php foreach ($rows as $row): $id = htmlspecialchars($row['id']); $url = $baseUrl . "/admin/erp/inventory/{$path}/{$id}"; ?>
          <tr>
            <?php if ($path === 'warehouses'): ?><td class="cell-muted erp-code"><?php echo htmlspecialchars($row['code']); ?></td><?php endif; ?>
            <td class="cell-primary"><?php echo htmlspecialchars($row['name']); ?>
              <?php if (!($row['is_active'] ?? true)): ?><span class="vtx-tag ms-2">Inactive</span><?php endif; ?>
              <?php if (($row['address'] ?? '') !== ''): ?><div class="cell-muted"><?php echo htmlspecialchars($row['address']); ?></div><?php endif; ?></td>
            <td class="erp-num cell-muted"><?php echo (int) $row['products'], (int) $row['products'] === 1 ? ' product' : ' products', $path === 'warehouses' ? ' in stock' : ''; ?></td>
            <td class="erp-actions">
              <?php if ($canEdit): ?>
              <div class="cell-actions">
                <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="<?php echo $url; ?>/form" data-form-title="Edit <?php echo $one; ?>" data-form-size="modal-md"><i class="pi pi-edit"></i></button>
                <form id="del-<?php echo $id; ?>" method="POST" action="<?php echo $url; ?>/delete" hidden>
                  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
                </form>
                <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-<?php echo $id; ?>" data-confirm-title="Delete" data-confirm-message="Delete &quot;<?php echo htmlspecialchars($row['name']); ?>&quot;?"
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
  <?php endforeach; ?>
</div>
