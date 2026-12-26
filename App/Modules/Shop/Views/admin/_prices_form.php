<?php
use App\CMS\Money;
$plain = static fn(?string $value): string => $value === null ? '' : htmlspecialchars(Money::plain($value));
?>
<form method="POST" action="{{baseUrl}}/admin/shop/items/<?php echo htmlspecialchars($item['id']); ?>/prices" data-crud-form>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <?php if ($offers === []): ?>
  <p class="cell-muted">This product has no active variants yet. Add them in the catalogue.</p>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table shop-lines">
      <thead><tr><th><?php echo $item['kind'] === 'group' ? 'Variant' : 'Product'; ?></th><th class="text-end">Catalogue</th><th>Shop price</th><th>Sale price</th></tr></thead>
      <tbody>
        <?php foreach ($offers as $offer): $name = $offer['values'] === [] ? $offer['name'] : implode(' / ', $offer['values']); ?>
        <tr>
          <td class="cell-primary"><?php echo htmlspecialchars($name); ?><input type="hidden" name="product_id[]" value="<?php echo htmlspecialchars($offer['product_id']); ?>"></td>
          <td class="text-end text-nowrap cell-muted"><?php echo Money::isZero($offer['catalogue_price']) ? 'None' : htmlspecialchars(Money::withSymbol($offer['catalogue_price'])); ?></td>
          <td><input class="form-control" type="text" inputmode="decimal" name="price[]" value="<?php echo $plain($offer['own_price']); ?>" placeholder="<?php echo Money::isZero($offer['catalogue_price']) ? '' : $plain($offer['catalogue_price']); ?>" aria-label="Shop price of <?php echo htmlspecialchars($name); ?>"></td>
          <td><input class="form-control" type="text" inputmode="decimal" name="sale_price[]" value="<?php echo $plain($offer['sale_price']); ?>" aria-label="Sale price of <?php echo htmlspecialchars($name); ?>"></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="vtx-help mb-3">Enter final prices, with tax. Without a shop price, the price of the catalogue applies. A sale shows both prices, the higher one crossed out.</p>
  <div class="row g-3">
    <?php foreach ($period as $name => $field): $id = 'sp-' . str_replace('_', '-', $name); ?>
    <div class="vtx-field <?php echo $field['col']; ?>">
      <label class="vtx-label" for="<?php echo $id; ?>">Sale <?php echo strtolower($field['label']); ?></label>
      <input class="form-control" type="datetime-local" id="<?php echo $id; ?>" name="<?php echo $name; ?>" value="<?php echo htmlspecialchars($field['value']); ?>">
      <div class="vtx-help"><?php echo htmlspecialchars($field['help']); ?></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="d-flex justify-content-end gap-2 mt-3">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <?php if ($offers !== []): ?><button type="submit" class="btn btn-primary btn-sm">Save</button><?php endif; ?>
  </div>
  <input type="hidden" name="form_end" value="1">
</form>
