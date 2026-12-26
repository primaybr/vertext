<?php $manage = \App\CMS\Auth::can('shop.listings'); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-layers me-2 text-primary"></i>Collections</h1>
    <p class="vtx-page-desc">Selections of products with a page of their own, picked by hand or by conditions.</p>
  </div>
  <?php if ($manage): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/shop/collections/form" data-form-title="New Collection"><i class="pi pi-plus me-1"></i> Add Collection</button>
  <?php endif; ?>
</div>

<div class="vtx-panel" id="shop-collections" data-ajax-refreshable>
  <?php if (empty($collections)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-layers"></i></div>
    <div class="vtx-empty-title">No collections yet</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th></th><th>Name</th><th>Products</th><th class="text-end">In the shop</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($collections as $collection): $id = htmlspecialchars($collection['id']); $name = htmlspecialchars($collection['name']); ?>
        <tr>
          <td class="vtx-thumb-cell"><?php foreach ($collection['pictures'] as $picture): ?><img class="vtx-thumb" src="<?php echo htmlspecialchars($picture['thumbnail_url']); ?>" alt="" loading="lazy"><?php endforeach; ?></td>
          <td class="cell-primary"><?php echo $name; ?><?php if (!$collection['is_published']): ?><span class="vtx-tag gray ms-2">Hidden</span><?php endif; ?></td>
          <td class="cell-muted"><?php echo $collection['rules'] === null ? 'Picked by hand' : 'By conditions'; ?></td>
          <td class="text-end"><?php echo $collection['products']; ?></td>
          <td>
            <div class="cell-actions">
              <?php if ($collection['is_published']): ?><a class="vtx-icon-btn" title="Show in the shop" href="{{baseUrl}}/shop/collection/<?php echo htmlspecialchars($collection['slug']); ?>" target="_blank" rel="noopener"><i class="pi pi-eye"></i></a><?php endif; ?>
              <?php if ($manage): ?>
              <?php if ($collection['rules'] === null): ?><button type="button" class="vtx-icon-btn" title="Products" data-form-url="{{baseUrl}}/admin/shop/collections/<?php echo $id; ?>/products" data-form-title="Products of <?php echo $name; ?>"><i class="pi pi-list"></i></button><?php endif; ?>
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/shop/collections/<?php echo $id; ?>/form" data-form-title="Edit Collection"><i class="pi pi-edit"></i></button>
              <form id="del-collection-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/shop/collections/<?php echo $id; ?>/delete" hidden><input type="hidden" name="csrf_token" value="{{csrf_token}}"></form>
              <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-collection-<?php echo $id; ?>"
                      data-confirm-title="Delete collection" data-confirm-message="Move &quot;<?php echo $name; ?>&quot; to the trash? Its products stay in the shop."
                      data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
