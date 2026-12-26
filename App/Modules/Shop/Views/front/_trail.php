<nav class="shop-breadcrumb" aria-label="<?php echo $t('trail'); ?>">
  <?php foreach ($trail as [$name, $url]): ?><a href="<?php echo htmlspecialchars($url); ?>"><?php echo htmlspecialchars($name); ?></a><?php endforeach; ?>
  <span aria-current="page"><?php echo htmlspecialchars($here); ?></span>
</nav>
<?php foreach ($structured as $block): ?><script type="application/ld+json"><?php echo \App\Modules\Shop\StructuredData::json($block); ?></script><?php endforeach; ?>
