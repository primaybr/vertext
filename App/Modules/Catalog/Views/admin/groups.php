<?php $manage = \App\CMS\Auth::can('catalog.manage'); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-layers me-2 text-primary"></i>Variants</h1>
    <p class="vtx-page-desc">Products that come in several sizes, colours or other options.</p>
  </div>
  <?php if ($manage): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/catalog/groups/form" data-form-title="New Product with Variants"><i class="pi pi-plus me-1"></i> Add Product with Variants</button>
  <?php endif; ?>
</div>

<div class="vtx-panel mb-3">
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}/admin/catalog/groups" data-ajax-panel="catalog-groups" class="d-flex gap-2">
      <input class="form-control form-control-sm" type="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name or brand" aria-label="Search">
      <button type="submit" class="btn btn-outline-secondary btn-sm">Search</button>
    </form>
  </div>
</div>

<div class="vtx-panel" id="catalog-groups" data-ajax-refreshable>
  <?php if (empty($groups)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-layers"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' ? 'No products with variants yet' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th></th><th>Name</th><th>Options</th><th>Category</th><th>Brand</th><th class="text-end">Variants</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($groups as $group): $id = htmlspecialchars($group['id']); ?>
        <tr>
          <td class="vtx-thumb-cell"><?php foreach ($group['pictures'] as $picture): ?><img class="vtx-thumb" src="<?php echo htmlspecialchars($picture['thumbnail_url']); ?>" alt="" loading="lazy"><?php endforeach; ?></td>
          <td class="cell-primary"><a href="{{baseUrl}}/admin/catalog/groups/<?php echo $id; ?>"><?php echo htmlspecialchars($group['name']); ?></a></td>
          <td class="cell-muted"><?php echo htmlspecialchars(implode(', ', array_column(\App\Modules\Catalog\Details::decode($group['options']), 'name'))); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($group['category_name'] ?? ''); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($group['brand']); ?></td>
          <td class="text-end"><?php echo (int) $group['variants']; ?></td>
          <td>
            <?php if ($manage): ?>
            <div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/catalog/groups/<?php echo $id; ?>/form" data-form-title="Edit Product with Variants"><i class="pi pi-edit"></i></button>
              <form id="del-group-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/catalog/groups/<?php echo $id; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-group-<?php echo $id; ?>"
                      data-confirm-title="Delete product with variants" data-confirm-message="Move &quot;<?php echo htmlspecialchars($group['name']); ?>&quot; to the trash? Its variants stay as separate products."
                      data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'products with variants'; $query = ['search' => $search]; require dirname(__DIR__, 3) . '/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
