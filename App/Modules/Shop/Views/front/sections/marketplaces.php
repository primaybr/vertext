<section class="container shop-section shop-stores">
  <h2><?php echo htmlspecialchars($block['headline']) ?: $t('buy_at'); ?></h2>
  <ul>
    <?php foreach ($stores as $store): if ($store['name'] . $store['image'] === '') { continue; }
        $inside = $store['image'] === '' ? '<span>' . htmlspecialchars($store['name']) . '</span>' : '<img src="' . htmlspecialchars($store['image']) . '" alt="' . htmlspecialchars($store['name']) . '" loading="lazy">'; ?>
    <li><?php if ($store['link'] === ''): echo $inside; else: ?><a href="<?php echo htmlspecialchars(\App\Modules\Shop\Customizer::link($baseUrl, $store['link'])); ?>"<?php echo str_starts_with($store['link'], '/') ? '' : ' target="_blank" rel="noopener"'; ?>><?php echo $inside; ?></a><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
</section>
