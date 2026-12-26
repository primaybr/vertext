<?php $manage = \App\CMS\Auth::can('catalog.manage'); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-folder me-2 text-primary"></i>Categories</h1>
    <p class="vtx-page-desc">How products are grouped. A category can be inside another one.</p>
  </div>
  <?php if ($manage): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/catalog/categories/form" data-form-title="New Category" data-form-size="modal-md"><i class="pi pi-plus me-1"></i> Add Category</button>
  <?php endif; ?>
</div>

<div class="vtx-panel" id="catalog-categories" data-ajax-refreshable>
  <?php if (empty($categories)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-folder"></i></div>
    <div class="vtx-empty-title">No categories yet</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th></th><th>Name</th><th class="text-end">Products</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($categories as $category): $id = htmlspecialchars($category['id']); ?>
        <tr>
          <td class="vtx-thumb-cell"><?php foreach ($category['pictures'] as $picture): ?><img class="vtx-thumb" src="<?php echo htmlspecialchars($picture['thumbnail_url']); ?>" alt="" loading="lazy"><?php endforeach; ?></td>
          <td class="cell-primary"><?php echo str_repeat('<span class="vtx-tree-step"></span>', (int) $category['depth']); ?><a href="{{baseUrl}}/admin/catalog?category=<?php echo $id; ?>"><?php echo htmlspecialchars($category['name']); ?></a></td>
          <td class="text-end"><?php echo (int) $category['products']; ?></td>
          <td>
            <?php if ($manage): ?>
            <div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/catalog/categories/<?php echo $id; ?>/form" data-form-title="Edit Category" data-form-size="modal-md"><i class="pi pi-edit"></i></button>
              <form id="del-category-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/catalog/categories/<?php echo $id; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-category-<?php echo $id; ?>"
                      data-confirm-title="Delete category" data-confirm-message="Delete &quot;<?php echo htmlspecialchars($category['name']); ?>&quot;?"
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
