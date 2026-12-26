<div class="container shop">
  <header class="shop-page-header shop-hero">
    <h1><?php echo htmlspecialchars($settings['shop_title']); ?></h1>
    <?php if ($settings['shop_intro'] !== ''): ?><p><?php echo nl2br(htmlspecialchars($settings['shop_intro'])); ?></p><?php endif; ?>
    <form class="shop-search" action="<?php echo htmlspecialchars(site_path($baseUrl, '/shop/products')); ?>" method="GET" role="search">
      <input type="search" name="q" maxlength="100" placeholder="<?php echo $t('search_placeholder'); ?>" aria-label="<?php echo $t('search_placeholder'); ?>">
      <button type="submit" class="shop-btn"><?php echo $t('search'); ?></button>
    </form>
  </header>

  <?php if ($categories !== []): ?>
  <section class="shop-section">
    <h2><?php echo $t('categories'); ?></h2>
    <div class="shop-categories">
      <?php foreach ($categories as $category): ?>
      <a class="shop-category" href="<?php echo htmlspecialchars($category['url']); ?>">
        <?php foreach ($category['pictures'] as $picture): ?><img src="<?php echo htmlspecialchars($picture['thumbnail_url']); ?>" alt="" loading="lazy"><?php endforeach; ?>
        <span><strong><?php echo htmlspecialchars($category['name']); ?></strong> <small><?php echo $t($category['total'] === 1 ? 'count_one' : 'count', ['count' => $category['total']]); ?></small></span>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php foreach ($rows as $row): ?>
  <section class="shop-section">
    <div class="shop-section-head">
      <h2><?php echo htmlspecialchars($row['title']); ?></h2>
      <a href="<?php echo htmlspecialchars($row['url']); ?>"><?php echo $t('see_all'); ?><span class="shop-hidden">: <?php echo htmlspecialchars($row['title']); ?></span></a>
    </div>
    <div class="shop-grid"><?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_cards', ['items' => $row['items'], 't' => $t]); ?></div>
  </section>
  <?php endforeach; ?>

  <?php if ($rows === []): ?><p class="shop-empty"><?php echo $t('empty'); ?></p><?php endif; ?>
  <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_tools', ['tools' => $tools, 't' => $t]); ?>
</div>
