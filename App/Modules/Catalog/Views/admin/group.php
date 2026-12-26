<?php
use App\CMS\Money;
$manage = \App\CMS\Auth::can('catalog.manage');
$url    = htmlspecialchars("{$baseUrl}/admin/catalog/groups/{$group['id']}");
$facts  = array_filter(['Category' => $group['category_name'] ?? '', 'Brand' => $group['brand']] + array_combine(array_column($options, 'name'), array_map(static fn(array $o): string => implode(', ', $o['values']), $options))
    + array_column($specifications, 1, 0) + ['Description' => $group['description']], static fn(string $value): bool => $value !== '');
?>
<div id="catalog-group" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-layers me-2 text-primary"></i><?php echo htmlspecialchars($group['name']); ?></h1>
      <p class="vtx-page-desc"><?php echo count($variants); ?> variants<?php echo $missing > 0 ? ", {$missing} more possible" : ''; ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/catalog/groups">All</a>
      <?php if ($manage): ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo $url; ?>/form" data-form-title="Edit Product with Variants"><i class="pi pi-edit me-1"></i> Edit</button>
      <?php if ($missing > 0): ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo $url; ?>/attach" data-form-title="Add an Existing Product"><i class="pi pi-link me-1"></i> Add Existing Product</button>
      <button type="button" class="btn btn-primary" data-form-url="<?php echo $url; ?>/variants" data-form-title="Add Variants"><i class="pi pi-plus me-1"></i> Add Variants</button>
      <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="vtx-panel mb-3">
    <?php if ($group['pictures'] !== []): ?>
    <div class="vtx-panel-body d-flex flex-wrap gap-2">
      <?php foreach ($group['pictures'] as $picture): ?><img class="vtx-thumb vtx-thumb-lg" src="<?php echo htmlspecialchars($picture['thumbnail_url']); ?>" alt="<?php echo htmlspecialchars($picture['alt']); ?>" loading="lazy"><?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="vtx-table-wrap"><table class="vtx-table"><tbody>
      <?php foreach ($facts as $label => $value): ?><tr><td class="cell-muted"><?php echo htmlspecialchars((string) $label); ?></td><td><?php echo nl2br(htmlspecialchars($value)); ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </div>

  <div class="vtx-panel">
    <?php if ($variants === []): ?>
    <div class="vtx-empty">
      <div class="vtx-empty-ico"><i class="pi pi-layers"></i></div>
      <div class="vtx-empty-title">No variants yet</div>
    </div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th></th><th>Code</th><?php foreach ($options as $option): ?><th><?php echo htmlspecialchars($option['name']); ?></th><?php endforeach; ?><th class="text-end">Sales price</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($variants as $variant): $id = htmlspecialchars($variant['id']); $label = htmlspecialchars($variant['name']); ?>
          <tr>
            <td class="vtx-thumb-cell"><?php foreach ($variant['pictures'] as $picture): ?><img class="vtx-thumb" src="<?php echo htmlspecialchars($picture['thumbnail_url']); ?>" alt="" loading="lazy"><?php endforeach; ?></td>
            <td class="cell-muted text-nowrap"><?php echo htmlspecialchars($variant['code']); ?><?php if (!$variant['is_active']): ?><span class="vtx-tag ms-2">Inactive</span><?php endif; ?></td>
            <?php foreach ($options as $option): ?><td><?php echo htmlspecialchars($variant['values'][$option['name']] ?? ''); ?></td><?php endforeach; ?>
            <td class="text-end text-nowrap"><?php echo htmlspecialchars(Money::withSymbol($variant['sales_price'])); ?></td>
            <td>
              <?php if ($manage): ?>
              <div class="cell-actions">
                <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/catalog/products/<?php echo $id; ?>/form" data-form-title="Edit Variant"><i class="pi pi-edit"></i></button>
                <form id="split-<?php echo $id; ?>" method="POST" action="<?php echo $url; ?>/detach/<?php echo $id; ?>" hidden><input type="hidden" name="csrf_token" value="{{csrf_token}}"></form>
                <button type="button" class="vtx-icon-btn" title="Make it a separate product" data-confirm-form="split-<?php echo $id; ?>"
                        data-confirm-title="Separate product" data-confirm-message="Make &quot;<?php echo $label; ?>&quot; a separate product? It keeps its code, price and stock."
                        data-confirm-label="Separate" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-unlink"></i></button>
                <form id="del-product-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/catalog/products/<?php echo $id; ?>/delete" hidden><input type="hidden" name="csrf_token" value="{{csrf_token}}"></form>
                <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-product-<?php echo $id; ?>"
                        data-confirm-title="Delete variant" data-confirm-message="Move &quot;<?php echo $label; ?>&quot; to the trash?"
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
</div>
