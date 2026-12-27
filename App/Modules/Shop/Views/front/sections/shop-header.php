<?php $text = $block['text'] ?: $settings['shop_intro']; ?>
<header class="container shop-page-header">
  <h1><?php echo htmlspecialchars($block['headline'] ?: $settings['shop_title']); ?></h1>
  <?php if ($text !== ''): ?><p><?php echo nl2br(htmlspecialchars($text)); ?></p><?php endif; ?>
  <?php if ($block['search']): ?>
  <form class="shop-search" action="<?php echo htmlspecialchars(site_path($baseUrl, '/shop/products')); ?>" method="GET" role="search">
    <input type="search" name="q" maxlength="100" placeholder="<?php echo $t('search_placeholder'); ?>" aria-label="<?php echo $t('search_placeholder'); ?>">
    <button type="submit" class="shop-btn"><?php echo $t('search'); ?></button>
  </form>
  <?php endif; ?>
</header>
