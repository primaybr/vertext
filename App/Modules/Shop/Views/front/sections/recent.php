<section class="container shop-section" data-shop-recent="<?php echo htmlspecialchars($cards); ?>"<?php echo $items === [] ? ' hidden' : ''; ?>>
  <h2><?php echo htmlspecialchars($block['headline']) ?: $t('recent'); ?></h2>
  <div class="shop-grid"><?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_cards', ['items' => $items, 'look' => $look, 't' => $t]); ?></div>
</section>
