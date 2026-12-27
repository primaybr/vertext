<?php
use App\CMS\Auth;
use App\CMS\Money;
[$canList, $canPrice, $canLink] = [Auth::can('shop.listings'), Auth::can('shop.prices'), Auth::can('shop.channels')];
$amount = static fn(array $item): string => $item['price'] === null ? '' : ($item['price'] === $item['price_to'] ? '' : 'from ') . Money::withSymbol($item['price']);
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-shopping-cart me-2 text-primary"></i>Shop Products</h1>
    <p class="vtx-page-desc">What your shop shows of the catalogue. Prices include everything customers pay.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="{{baseUrl}}/shop" target="_blank" rel="noopener"><i class="pi pi-eye me-1"></i> Open Shop</a>
    <?php if ($canLink): ?><button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/shop/links" data-form-title="Import Marketplace Links"><i class="pi pi-upload me-1"></i> Import Links</button><?php endif; ?>
    <?php if ($canPrice): ?><button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/shop/sale" data-form-title="Sale for Many Products"><i class="pi pi-tag me-1"></i> Sale</button><?php endif; ?>
    <?php if ($canList): ?><button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/shop/publish-many" data-form-title="Add Products to the Shop" data-form-size="modal-md"><i class="pi pi-plus me-1"></i> Add Products</button><?php endif; ?>
  </div>
</div>

<?php if ($isNew): ?>
<div class="vtx-panel mb-3">
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-shopping-cart"></i></div>
    <div class="vtx-empty-title">Set up your shop</div>
    <p class="vtx-empty-desc">Name it, choose the currency and the marketplaces you sell on, and begin with sample products if you like.</p>
    <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/shop/setup" data-form-title="Set up your shop"><i class="pi pi-play me-1"></i> Start</button>
  </div>
</div>
<?php endif; ?>
<?php if ($samples): ?>
<div class="vtx-alert vtx-alert-info mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
  <span>Your shop shows sample products, and visitors can see them. Remove them once you have your own.</span>
  <form id="remove-samples" method="POST" action="{{baseUrl}}/admin/shop/samples/delete" hidden><input type="hidden" name="csrf_token" value="{{csrf_token}}"></form>
  <button type="button" class="btn btn-sm btn-outline-secondary" data-confirm-form="remove-samples" data-confirm-ajax="true" data-confirm-title="Remove sample products"
          data-confirm-message="Delete the sample products for good, with their collection and pictures? This includes what you have changed in them. Your own products stay." data-confirm-label="Remove">Remove Samples</button>
</div>
<?php endif; ?>
<div class="vtx-panel mb-3">
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}/admin/shop" data-ajax-panel="shop-listings" class="row g-2">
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
        <input class="form-control form-control-sm" type="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name, code, or brand" aria-label="Search products">
        <button type="submit" class="btn btn-outline-secondary btn-sm">Search</button>
      </div>
    </form>
  </div>
</div>

<div class="vtx-panel" id="shop-listings" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach (\App\Modules\Shop\Listings::FILTERS as $key => $label): ?>
    <a href="{{baseUrl}}/admin/shop<?php echo $key === '' ? '' : "?filter={$key}"; ?>" class="vtx-filter-tab <?php echo $key === $filter ? 'active' : ''; ?>"><?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span></a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($items)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-package"></i></div>
    <div class="vtx-empty-title"><?php echo $counts[''] === 0 ? 'The catalogue is empty' : 'Nothing found'; ?></div>
    <?php if ($counts[''] === 0): ?><p class="vtx-empty-desc">Add products under <a href="{{baseUrl}}/admin/catalog">Catalog</a> first.</p><?php endif; ?>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th></th><th>Name</th><th>Shop</th><th class="text-end">Price</th><th>Marketplaces</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($items as $item): $id = htmlspecialchars($item['id']); $name = htmlspecialchars($item['name']); $isIn = $item['status'] === 'published'; $url = "{{baseUrl}}/admin/shop/items/{$id}"; ?>
        <tr>
          <td class="vtx-thumb-cell"><?php foreach ($item['pictures'] as $picture): ?><img class="vtx-thumb" src="<?php echo htmlspecialchars($picture['thumbnail_url']); ?>" alt="" loading="lazy"><?php endforeach; ?></td>
          <td class="cell-primary"><?php echo $name; ?>
            <?php if ($item['kind'] === 'group'): ?><span class="cell-muted ms-2"><?php echo (int) $item['variants']; ?> variants</span><?php endif; ?>
            <?php if ((string) $item['badge'] !== ''): ?><span class="vtx-tag ms-2"><?php echo htmlspecialchars($item['badge']); ?></span><?php endif; ?></td>
          <td><?php if ($isIn): ?><span class="vtx-tag green">In the shop</span><?php else: ?><span class="vtx-tag gray">Not in the shop</span><?php endif; ?></td>
          <td class="text-end text-nowrap"><?php echo htmlspecialchars($amount($item)); ?><?php if ($item['price'] === null): ?><span class="cell-muted">None</span><?php endif; ?>
            <?php if ($item['on_sale']): ?><span class="vtx-tag amber ms-2">Sale</span><?php endif; ?></td>
          <td class="cell-muted text-nowrap"><?php echo (int) $item['links']; ?> of <?php echo $channels; ?></td>
          <td>
            <div class="cell-actions">
              <?php if ($isIn && (int) $item['variants'] > 0): ?><a class="vtx-icon-btn" title="Show in the shop" href="{{baseUrl}}/shop/product/<?php echo htmlspecialchars($item['slug']); ?>" target="_blank" rel="noopener"><i class="pi pi-eye"></i></a><?php endif; ?>
              <?php if ($canPrice): ?><button type="button" class="vtx-icon-btn" title="Prices" data-form-url="<?php echo $url; ?>/prices" data-form-title="Prices of <?php echo $name; ?>"><i class="pi pi-tag"></i></button><?php endif; ?>
              <?php if ($canLink): ?><button type="button" class="vtx-icon-btn" title="Marketplace links" data-form-url="<?php echo $url; ?>/links" data-form-title="Where to buy <?php echo $name; ?>" data-form-size="modal-xl"><i class="pi pi-link"></i></button><?php endif; ?>
              <?php if ($canList): ?>
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="<?php echo $url; ?>/listing" data-form-title="<?php echo $name; ?> in the Shop"><i class="pi pi-edit"></i></button>
              <form id="status-<?php echo $id; ?>" method="POST" action="<?php echo $url; ?>/<?php echo $isIn ? 'unpublish' : 'publish'; ?>" hidden><input type="hidden" name="csrf_token" value="{{csrf_token}}"></form>
              <button type="button" class="vtx-icon-btn" title="<?php echo $isIn ? 'Take out of the shop' : 'Put in the shop'; ?>" data-confirm-form="status-<?php echo $id; ?>"
                      data-confirm-title="<?php echo $isIn ? 'Take out of the shop' : 'Put in the shop'; ?>" data-confirm-message="<?php echo $isIn ? "Take &quot;{$name}&quot; out of the shop? Its prices, texts and links are kept." : "Show &quot;{$name}&quot; in the shop?"; ?>"
                      data-confirm-label="<?php echo $isIn ? 'Take out' : 'Show'; ?>" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-<?php echo $isIn ? 'minus-circle' : 'plus'; ?>"></i></button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'products'; $query = ['filter' => $filter, 'category' => $category, 'search' => $search]; require dirname(__DIR__, 3) . '/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
