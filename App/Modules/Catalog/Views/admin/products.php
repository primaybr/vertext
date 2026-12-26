<?php
use App\CMS\Money;
$manage = \App\CMS\Auth::can('catalog.manage');
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-package me-2 text-primary"></i>Products</h1>
    <p class="vtx-page-desc">The goods and services you sell.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/catalog/export?<?php echo htmlspecialchars(http_build_query(array_filter(['filter' => $filter, 'category' => $category, 'search' => $search]))); ?>"><i class="pi pi-download me-1"></i> Export</a>
    <?php if ($manage): ?>
    <button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/catalog/import" data-form-title="Import Products"><i class="pi pi-upload me-1"></i> Import</button>
    <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/catalog/products/form" data-form-title="New Product"><i class="pi pi-plus me-1"></i> Add Product</button>
    <?php endif; ?>
  </div>
</div>

<div class="vtx-panel mb-3">
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}/admin/catalog" data-ajax-panel="catalog-products" class="row g-2">
      <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
      <?php if ($categories !== []): ?>
      <div class="col-md-4">
        <select class="form-select" name="category" data-vtx-select data-searchable aria-label="Category">
          <option value="">All categories</option>
          <?php foreach ($categories as $key => $path): ?><option value="<?php echo htmlspecialchars($key); ?>" <?php echo $key === $category ? 'selected' : ''; ?>><?php echo htmlspecialchars($path); ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div class="<?php echo $categories === [] ? 'col-12' : 'col-md-8'; ?> d-flex gap-2">
        <input class="form-control form-control-sm" type="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name, code, barcode, or brand" aria-label="Search products">
        <button type="submit" class="btn btn-outline-secondary btn-sm">Search</button>
      </div>
    </form>
  </div>
</div>

<div class="vtx-panel" id="catalog-products" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach (\App\Modules\Catalog\Products::FILTERS as $key => $label): ?>
    <a href="{{baseUrl}}/admin/catalog<?php echo $key === '' ? '' : "?filter={$key}"; ?>" class="vtx-filter-tab <?php echo $key === $filter ? 'active' : ''; ?>"><?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span></a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($products)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-package"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' && $filter === '' && $category === '' ? 'No products yet' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th></th><th>Code</th><th>Name</th><th>Category</th><th>Unit</th><th class="text-end">Sales price</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($products as $product): $id = htmlspecialchars($product['id']); ?>
        <tr>
          <td class="vtx-thumb-cell"><?php foreach ($product['pictures'] as $picture): ?><img class="vtx-thumb" src="<?php echo htmlspecialchars($picture['thumbnail_url']); ?>" alt="" loading="lazy"><?php endforeach; ?></td>
          <td class="cell-muted text-nowrap"><?php echo htmlspecialchars($product['code']); ?></td>
          <td class="cell-primary"><?php echo htmlspecialchars($product['name']); ?>
            <?php if ($product['group_id'] !== null): ?><a class="vtx-tag ms-2" href="{{baseUrl}}/admin/catalog/groups/<?php echo htmlspecialchars($product['group_id']); ?>">Variant</a><?php endif; ?>
            <?php if ($product['type'] === 'service'): ?><span class="vtx-tag ms-2">Service</span><?php endif; ?>
            <?php if (!$product['is_active']): ?><span class="vtx-tag ms-2">Inactive</span><?php endif; ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($product['category_name'] ?? ''); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($product['unit']); ?></td>
          <td class="text-end text-nowrap"><?php echo htmlspecialchars(Money::withSymbol($product['sales_price'])); ?></td>
          <td>
            <?php if ($manage): ?>
            <div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/catalog/products/<?php echo $id; ?>/form" data-form-title="Edit Product"><i class="pi pi-edit"></i></button>
              <form id="del-product-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/catalog/products/<?php echo $id; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-product-<?php echo $id; ?>"
                      data-confirm-title="Delete product" data-confirm-message="Move &quot;<?php echo htmlspecialchars($product['name']); ?>&quot; to the trash?"
                      data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'products'; $query = ['filter' => $filter, 'category' => $category, 'search' => $search]; require dirname(__DIR__, 3) . '/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
