<?php $byCode = $settings['shop_show_code'] === '1'; ?>
<?php if ($byCode || $product['specifications'] !== [] || array_filter(array_column($offers, 'weight')) || array_filter(array_column($offers, 'size'))): ?>
<section class="container shop-section shop-text">
  <h2><?php echo htmlspecialchars($block['headline']) ?: $t('details'); ?></h2>
  <table class="shop-facts">
    <tbody>
      <?php foreach ($product['specifications'] as [$label, $value]): ?><tr><th scope="row"><?php echo htmlspecialchars($label); ?></th><td><?php echo htmlspecialchars($value); ?></td></tr><?php endforeach; ?>
      <?php foreach (['weight', 'size', 'code'] as $fact): if ($fact === 'code' ? !$byCode : !array_filter(array_column($offers, $fact))) { continue; } ?>
      <tr<?php echo $chosen[$fact] === '' ? ' hidden' : ''; ?>><th scope="row"><?php echo $t($fact); ?></th><td data-shop-text="<?php echo $fact; ?>"><?php echo htmlspecialchars($chosen[$fact]); ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
