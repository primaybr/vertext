<?php
$name   = htmlspecialchars($item['name']);
$price  = $item['price'] === null ? '' : \App\CMS\Money::withSymbol($item['price']);
$isSale = $item['on_sale'] && $item['price'] !== null;
$less   = $isSale && $look['sale'] === 'percent' ? (int) floor(100 - 100 * (float) $item['price'] / (float) $item['regular']) : 0;
$badge  = $look['badges'] ? (string) $item['badge'] : '';
$tag    = $isSale && $look['sale'] !== 'none' ? ($less > 0 ? "-{$less}%" : $t('sale')) : '';
?>
<article class="shop-card">
  <div class="shop-card-image">
    <?php foreach ($item['pictures'] as $picture): ?><img src="<?php echo htmlspecialchars($picture['medium_url']); ?>" alt="" loading="lazy"><?php endforeach; ?>
    <?php if ($item['pictures'] === []): ?><i class="pi pi-image" aria-hidden="true"></i><?php endif; ?>
    <?php if ($tag . $badge !== ''): ?>
    <div class="shop-badges">
      <?php if ($tag !== ''): ?><span class="shop-badge shop-badge-sale"><?php echo $tag; ?></span><?php endif; ?>
      <?php if ($badge !== ''): ?><span class="shop-badge"><?php echo htmlspecialchars($badge); ?></span><?php endif; ?>
    </div>
    <?php endif; ?>
    <button type="button" class="shop-card-compare" data-shop-compare="<?php echo htmlspecialchars($item['slug']); ?>" aria-pressed="false" aria-label="<?php echo $t('compare_product', ['product' => $item['name']]); ?>" title="<?php echo $t('compare'); ?>" hidden><i class="pi pi-layers" aria-hidden="true"></i></button>
  </div>
  <div class="shop-card-text">
    <?php if ($item['brand'] !== ''): ?><p class="shop-card-brand"><?php echo htmlspecialchars($item['brand']); ?></p><?php endif; ?>
    <h3 class="shop-card-name"><a href="<?php echo htmlspecialchars($item['url']); ?>"><?php echo $name; ?></a></h3>
    <?php if ($price === ''): ?>
    <p class="shop-card-none"><?php echo $t('no_price'); ?></p>
    <?php else: ?>
    <p class="shop-price"><span class="shop-price-now"><?php echo $item['price'] === $item['price_to'] ? htmlspecialchars($price) : $t('from', ['price' => $price]); ?></span>
      <?php if ($isSale && $item['regular'] !== $item['price']): ?><s><span class="shop-hidden"><?php echo $t('before'); ?> </span><?php echo htmlspecialchars(\App\CMS\Money::withSymbol($item['regular'])); ?></s><?php endif; ?></p>
    <?php endif; ?>
  </div>
</article>
