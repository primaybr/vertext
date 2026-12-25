<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
$manage = Auth::can('erp.inventory.products');
$link   = static fn(array $query): string => '?' . htmlspecialchars(http_build_query(array_filter($query, static fn($v): bool => $v !== '' && $v !== 1)));
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-package me-2 text-primary"></i>Products</h1>
    <p class="vtx-page-desc">Goods you keep in stock, and services.</p>
  </div>
  <?php if ($manage && $hasUnits): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/inventory/products/form" data-form-title="New Product"><i class="pi pi-plus me-1"></i> Add Product</button>
  <?php endif; ?>
</div>

<?php if (!$hasUnits): ?>
<div class="vtx-panel">
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-package"></i></div>
    <div class="vtx-empty-title">Finish the company setup first</div>
    <div class="vtx-empty-desc">Products are counted in units, such as pieces or kilograms, which the setup adds.</div>
    <a href="{{baseUrl}}/admin/erp" class="btn btn-primary erp-hint">Open ERP Overview</a>
  </div>
</div>
<?php else: ?>
<div class="vtx-panel mb-3">
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}/admin/erp/inventory" data-ajax-panel="erp-products" class="d-flex flex-wrap gap-2">
      <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
      <?php if ($categories !== []): ?>
      <div class="erp-line-wide">
        <select class="form-select" name="category" data-vtx-select aria-label="Category">
          <option value="">All categories</option>
          <?php foreach ($categories as $row): ?><option value="<?php echo htmlspecialchars($row['id']); ?>" <?php echo $row['id'] === $category ? 'selected' : ''; ?>><?php echo htmlspecialchars($row['name']); ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <input class="form-control form-control-sm erp-grow" type="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name, code, or barcode" aria-label="Search products">
      <button type="submit" class="btn btn-outline-secondary btn-sm">Search</button>
    </form>
  </div>
</div>

<div class="vtx-panel" id="erp-products" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach (\App\Modules\ErpInventory\Products::FILTERS as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/inventory<?php echo $link(['filter' => $key]); ?>" class="vtx-filter-tab <?php echo $key === $filter ? 'active' : ''; ?>"><?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span></a>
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
      <thead><tr><th>Code</th><th>Name</th><th>Category</th><th class="erp-num">Sales price</th><th class="erp-num">In stock</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($products as $product): $id = htmlspecialchars($product['id']); ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($product['code']); ?></td>
          <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/inventory/products/<?php echo $id; ?>"><?php echo htmlspecialchars($product['name']); ?></a>
            <?php if (!$product['is_active']): ?><span class="vtx-tag ms-2">Inactive</span><?php endif; ?>
            <?php if ($product['is_low']): ?><span class="vtx-tag warning ms-2">Low stock</span><?php endif; ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($product['category_name'] ?? ''); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::format($product['sales_price'])); ?></td>
          <td class="erp-num"><?php echo $product['type'] === 'service' ? '<span class="cell-muted">Service</span>' : htmlspecialchars(Money::plain($product['quantity']) . ' ' . $product['unit']); ?></td>
          <td>
            <?php if ($manage): ?>
            <div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/erp/inventory/products/<?php echo $id; ?>/form" data-form-title="Edit Product"><i class="pi pi-edit"></i></button>
              <form id="del-product-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/erp/inventory/products/<?php echo $id; ?>/delete" hidden>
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
  <?php if ($pages > 1): ?>
  <div class="vtx-panel-foot d-flex align-items-center justify-content-between">
    <span>Page <?php echo $page; ?> of <?php echo $pages; ?>, <?php echo $total; ?> products</span>
    <span>
      <?php if ($page > 1): ?><a href="{{baseUrl}}/admin/erp/inventory<?php echo $link(['filter' => $filter, 'category' => $category, 'search' => $search, 'page' => $page - 1]); ?>" class="btn btn-sm btn-outline-secondary">Previous</a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="{{baseUrl}}/admin/erp/inventory<?php echo $link(['filter' => $filter, 'category' => $category, 'search' => $search, 'page' => $page + 1]); ?>" class="btn btn-sm btn-outline-secondary">Next</a><?php endif; ?>
    </span>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php endif; ?>
