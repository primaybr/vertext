<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
$url     = $baseUrl . '/admin/catalog/products/' . $product['id'];
$isStock = $product['type'] === 'stock';
$unit    = ' ' . $product['unit'];
$facts   = array_filter([
    'Type' => $isStock ? 'Goods in stock' : 'Service', 'Category' => $product['category_name'] ?? '', 'Barcode' => $product['barcode'],
    'Sales price' => Money::withSymbol($product['sales_price']) . (isset($taxes[$product['sales_tax_id']]) ? ', ' . $taxes[$product['sales_tax_id']] : ''),
    'Purchase price' => ($product['purchase_price'] === null ? 'Not entered yet' : Money::withSymbol($product['purchase_price'])) . (isset($taxes[$product['purchase_tax_id']]) ? ', ' . $taxes[$product['purchase_tax_id']] : ''),
    'Reorder at' => $product['min_stock'] === null ? '' : Money::plain($product['min_stock']) . $unit, 'Description' => $product['description'],
], static fn(string $value): bool => $value !== '');
?>
<div id="erp-product" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-package me-2 text-primary"></i><?php echo htmlspecialchars($product['name']); ?></h1>
      <p class="vtx-page-desc"><?php echo htmlspecialchars($product['code']); ?><?php echo $product['is_active'] ? '' : ', inactive'; ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/inventory">All Products</a>
      <?php if (Auth::can('catalog.manage')): ?>
      <button type="button" class="btn btn-primary" data-form-url="<?php echo htmlspecialchars($url); ?>/form" data-form-title="Edit Product"><i class="pi pi-edit me-1"></i> Edit</button>
      <?php endif; ?>
    </div>
  </div>

  <div class="row g-3 mb-3">
    <div class="<?php echo $isStock ? 'col-lg-6' : 'col-12'; ?>">
      <div class="vtx-panel">
        <div class="vtx-table-wrap"><table class="vtx-table"><tbody>
          <?php foreach ($facts as $label => $value): ?><tr><td class="cell-muted erp-actions"><?php echo $label; ?></td><td><?php echo nl2br(htmlspecialchars($value)); ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      </div>
    </div>
    <?php if ($isStock): ?>
    <div class="col-lg-6">
      <div class="vtx-panel">
        <div class="vtx-table-wrap"><table class="vtx-table">
          <tbody>
            <?php foreach ($balances as $balance): ?><tr><td><?php echo htmlspecialchars($balance['name']); ?></td><td class="erp-num"><?php echo htmlspecialchars(Money::plain($balance['quantity']) . $unit); ?></td></tr><?php endforeach; ?>
            <tr class="erp-total"><td>In stock</td><td class="erp-num"><?php echo htmlspecialchars(Money::plain($stock['quantity']) . $unit); ?></td></tr>
            <tr><td class="cell-muted">Average cost</td><td class="erp-num"><?php echo htmlspecialchars(Money::plain($stock['average_cost'])); ?></td></tr>
            <tr><td class="cell-muted">Value</td><td class="erp-num"><?php echo htmlspecialchars(Money::withSymbol($stock['value'])); ?></td></tr>
          </tbody>
        </table></div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($isStock): ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Stock movements</h2></div>
    <?php if ($moves === []): ?>
    <div class="vtx-empty"><div class="vtx-empty-ico"><i class="pi pi-refresh"></i></div><div class="vtx-empty-title">No movements yet</div></div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Date</th><th>Document</th><th>Description</th><th>Warehouse</th><th class="erp-num">Quantity</th><th class="erp-num">Value</th><th class="erp-num">In stock after</th></tr></thead>
        <tbody>
          <?php foreach ($moves as $move): $isIn = Money::cmp($move['quantity'], '0') > 0; ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($move['move_date'])); ?></td>
            <td class="cell-primary erp-nowrap"><?php if ($move['source_url'] !== ''): ?><a href="{{baseUrl}}<?php echo htmlspecialchars($move['source_url']); ?>"><?php echo htmlspecialchars($move['reference']); ?></a><?php else: echo htmlspecialchars($move['reference']); endif; ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($move['description']); ?></td>
            <td><?php echo htmlspecialchars($move['warehouse_name']); ?></td>
            <td class="erp-num <?php echo $isIn ? 'text-success' : 'text-danger'; ?>"><?php echo ($isIn ? '+' : '') . htmlspecialchars(Money::plain($move['quantity'])); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($move['value'])); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::plain($move['total_quantity'])); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pages > 1): ?>
    <div class="vtx-panel-foot d-flex align-items-center justify-content-between">
      <span>Page <?php echo $page; ?> of <?php echo $pages; ?>, <?php echo $total; ?> movements</span>
      <span>
        <?php if ($page > 1): ?><a href="?page=<?php echo $page - 1; ?>" class="btn btn-sm btn-outline-secondary">Previous</a><?php endif; ?>
        <?php if ($page < $pages): ?><a href="?page=<?php echo $page + 1; ?>" class="btn btn-sm btn-outline-secondary">Next</a><?php endif; ?>
      </span>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
