<tr data-line>
  <td class="shop-line-select">
    <select class="form-select" name="channel_id[]" data-vtx-select aria-label="Marketplace">
      <?php foreach ($channels as $channel): ?><option value="<?php echo htmlspecialchars($channel['id']); ?>"<?php echo ($link['channel_id'] ?? '') === $channel['id'] ? ' selected' : ''; ?>><?php echo htmlspecialchars($channel['name'] . ($channel['is_active'] ? '' : ' (hidden)')); ?></option><?php endforeach; ?>
    </select>
    <?php if ($variants === []): ?><input type="hidden" name="variant_id[]" value=""><?php endif; ?>
  </td>
  <?php if ($variants !== []): ?>
  <td class="shop-line-select">
    <select class="form-select" name="variant_id[]" data-vtx-select data-searchable aria-label="Variant">
      <option value="">All variants</option>
      <?php foreach ($variants as $id => $name): ?><option value="<?php echo htmlspecialchars($id); ?>"<?php echo ($link['product_id'] ?? '') === $id ? ' selected' : ''; ?>><?php echo htmlspecialchars($name); ?></option><?php endforeach; ?>
    </select>
  </td>
  <?php endif; ?>
  <td class="shop-line-wide"><input class="form-control" type="url" name="url[]" maxlength="500" value="<?php echo htmlspecialchars($link['url'] ?? ''); ?>" placeholder="https://" aria-label="Address"></td>
  <td class="shop-line-number"><input class="form-control" type="text" inputmode="decimal" name="link_price[]" value="<?php echo isset($link['price']) ? htmlspecialchars(\App\CMS\Money::plain($link['price'])) : ''; ?>" aria-label="Price there"></td>
  <td><button type="button" class="vtx-icon-btn danger" title="Remove link" data-line-remove><i class="pi pi-times"></i></button></td>
</tr>
