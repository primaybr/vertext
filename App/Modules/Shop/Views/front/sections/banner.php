<?php $beside = $block['layout'] === 'side' && $block['image'] !== ''; ?>
<section class="container shop-section shop-text-<?php echo $block['side']; ?>">
  <div class="<?php echo $beside ? 'shop-beside' : 'shop-cover' . ($block['image'] === '' ? ' shop-cover-plain' : ''); ?>">
    <?php if ($block['image'] !== ''): ?><img src="<?php echo htmlspecialchars($block['image']); ?>" alt="" loading="lazy"><?php endif; ?>
    <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_message', ['message' => $block, 'baseUrl' => $baseUrl]); ?>
  </div>
</section>
