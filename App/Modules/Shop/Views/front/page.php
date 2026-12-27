<div class="<?php echo $classes; ?>"<?php if (isset($product)): ?> data-shop-product data-visit="<?php echo htmlspecialchars($tools['visit']); ?>" data-listing="<?php echo htmlspecialchars($product['listing_id']); ?>" data-slug="<?php echo htmlspecialchars($product['slug']); ?>"<?php endif; ?>>
  <?php if ($heading !== ''): ?><h1 class="shop-hidden"><?php echo htmlspecialchars($heading); ?></h1><?php endif; ?>
  <?php echo $sections; ?>
  <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_tools', ['tools' => $tools, 't' => $t]); ?>
</div>
