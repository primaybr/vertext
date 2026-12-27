<?php $large = $block['pictures'] === 'large'; ?>
<section class="container shop-section">
  <h2><?php echo htmlspecialchars($block['headline']) ?: $t('categories'); ?></h2>
  <div class="shop-categories<?php echo $large ? ' shop-categories-large' : ''; ?>">
    <?php foreach ($categories as $category): ?>
    <a class="shop-category" href="<?php echo htmlspecialchars($category['url']); ?>">
      <?php foreach ($category['pictures'] as $picture): ?><img src="<?php echo htmlspecialchars($picture[$large ? 'medium_url' : 'thumbnail_url']); ?>" alt="" loading="lazy"><?php endforeach; ?>
      <?php if ($large && $category['pictures'] === []): ?><i class="pi pi-image" aria-hidden="true"></i><?php endif; ?>
      <span><strong><?php echo htmlspecialchars($category['name']); ?></strong><?php if ($block['count']): ?> <small><?php echo $t($category['total'] === 1 ? 'count_one' : 'count', ['count' => $category['total']]); ?></small><?php endif; ?></span>
    </a>
    <?php endforeach; ?>
  </div>
</section>
