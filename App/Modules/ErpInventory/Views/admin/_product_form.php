<?php
$value = static fn(string $name): string => htmlspecialchars((string) ($product[$name] ?? ''));
$plain = static fn(?string $number): string => $number === null || \App\Modules\ErpCore\Money::isZero($number) ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::plain($number));
$new   = !isset($product['id']);
?>
<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="row g-3">
    <div class="vtx-field col-md-8">
      <label class="vtx-label" for="pr-name">Name <span class="text-danger">*</span></label>
      <input class="form-control" type="text" id="pr-name" name="name" maxlength="200" value="<?php echo $value('name'); ?>" required autofocus>
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="pr-code">Code</label>
      <input class="form-control" type="text" id="pr-code" name="code" maxlength="40" value="<?php echo $value('code'); ?>" placeholder="Given out when empty">
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="pr-type">Type</label>
      <?php if ($fixed): ?>
      <input type="hidden" name="type" value="<?php echo $value('type'); ?>"><input class="form-control" type="text" id="pr-type" value="Goods in stock" disabled>
      <?php else: ?>
      <select class="form-select" id="pr-type" name="type" data-vtx-select>
        <option value="stock">Goods in stock</option>
        <option value="service" <?php echo ($product['type'] ?? '') === 'service' ? 'selected' : ''; ?>>Service</option>
      </select>
      <?php endif; ?>
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="pr-unit">Unit</label>
      <?php if ($fixed): ?>
      <input type="hidden" name="unit_id" value="<?php echo $value('unit_id'); ?>"><input class="form-control" type="text" id="pr-unit" value="<?php echo htmlspecialchars(array_column($units, 'name', 'id')[$product['unit_id']]); ?>" disabled>
      <div class="vtx-help">Fixed because there are stock movements.</div>
      <?php else: ?>
      <select class="form-select" id="pr-unit" name="unit_id" data-vtx-select data-searchable>
        <?php foreach ($units as $unit): ?><option value="<?php echo htmlspecialchars($unit['id']); ?>" <?php echo $unit['id'] === ($product['unit_id'] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars("{$unit['name']} ({$unit['code']})"); ?></option><?php endforeach; ?>
      </select>
      <?php endif; ?>
    </div>
    <div class="vtx-field col-md-4">
      <label class="vtx-label" for="pr-category">Category</label>
      <select class="form-select" id="pr-category" name="category_id" data-vtx-select data-searchable>
        <option value="">- None -</option>
        <?php foreach ($categories as $category): ?><option value="<?php echo htmlspecialchars($category['id']); ?>" <?php echo $category['id'] === ($product['category_id'] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars($category['name']); ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php foreach (['sales' => 'Sales', 'purchase' => 'Purchase'] as $side => $label): ?>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="pr-<?php echo $side; ?>-price"><?php echo $label; ?> price, without tax</label>
      <input class="form-control" type="text" id="pr-<?php echo $side; ?>-price" name="<?php echo $side; ?>_price" inputmode="decimal" value="<?php echo $plain($product["{$side}_price"] ?? null); ?>">
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="pr-<?php echo $side; ?>-tax"><?php echo $label; ?> tax</label>
      <select class="form-select" id="pr-<?php echo $side; ?>-tax" name="<?php echo $side; ?>_tax_id" data-vtx-select>
        <option value="">- None -</option>
        <?php foreach ($taxes as $tax): ?><option value="<?php echo htmlspecialchars($tax['id']); ?>" <?php echo $tax['id'] === ($product["{$side}_tax_id"] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars($tax['name']); ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php endforeach; ?>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="pr-min">Reorder at</label>
      <input class="form-control" type="text" id="pr-min" name="min_stock" inputmode="decimal" value="<?php echo $plain($product['min_stock'] ?? null); ?>">
      <div class="vtx-help">Warns when this much or less is left. Leave empty for no warning.</div>
    </div>
    <div class="vtx-field col-md-6">
      <label class="vtx-label" for="pr-barcode">Barcode</label>
      <input class="form-control" type="text" id="pr-barcode" name="barcode" maxlength="60" value="<?php echo $value('barcode'); ?>">
    </div>
    <div class="vtx-field col-12">
      <label class="vtx-label" for="pr-description">Description</label>
      <textarea class="form-control" id="pr-description" name="description" rows="3" maxlength="5000"><?php echo $value('description'); ?></textarea>
    </div>
    <div class="vtx-field-check col-12">
      <input type="checkbox" class="form-check-input" id="pr-active" name="is_active" value="1" <?php echo $new || $product['is_active'] ? 'checked' : ''; ?>>
      <label for="pr-active">Active: can be used in new documents</label>
    </div>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
