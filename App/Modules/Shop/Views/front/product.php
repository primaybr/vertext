<?php
$name     = htmlspecialchars($product['name']);
$multiple = count($offers) > 1;
$picture  = $product['pictures'][$chosen['picture']] ?? null;
$byCode   = $settings['shop_show_code'] === '1';
$page     = $trail[0][1] . "/product/{$product['slug']}";
?>
<div class="container shop" data-shop-product data-visit="<?php echo htmlspecialchars($tools['visit']); ?>" data-listing="<?php echo htmlspecialchars($product['listing_id']); ?>" data-slug="<?php echo htmlspecialchars($product['slug']); ?>">
  <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_trail', ['trail' => $trail, 'here' => $product['name'], 'structured' => $structured, 't' => $t]); ?>
  <div class="shop-product">
    <div class="shop-gallery">
      <?php if ($picture === null): ?>
      <div class="shop-picture shop-picture-none"><i class="pi pi-image" aria-hidden="true"></i></div>
      <?php else: ?>
      <a class="shop-picture" href="<?php echo htmlspecialchars($picture['url']); ?>" data-shop-picture target="_blank" rel="noopener">
        <img src="<?php echo htmlspecialchars($picture['medium_url']); ?>" alt="<?php echo htmlspecialchars($picture['alt'] ?: $product['name']); ?>" fetchpriority="high">
      </a>
      <?php if (count($product['pictures']) > 1): ?>
      <div class="shop-thumbs">
        <?php foreach ($product['pictures'] as $i => $thumb): ?>
        <a href="<?php echo htmlspecialchars($thumb['url']); ?>" data-shop-thumb="<?php echo $i; ?>" data-medium="<?php echo htmlspecialchars($thumb['medium_url']); ?>"<?php echo $i === $chosen['picture'] ? ' aria-current="true"' : ''; ?> target="_blank" rel="noopener"><img src="<?php echo htmlspecialchars($thumb['thumbnail_url']); ?>" alt="<?php echo htmlspecialchars($thumb['alt'] ?: $t('picture', ['number' => $i + 1])); ?>" loading="lazy"></a>
        <?php endforeach; ?>
      </div>
      <?php endif; endif; ?>
    </div>

    <div class="shop-buy">
      <?php if ((string) $product['badge'] !== ''): ?><span class="shop-badge"><?php echo htmlspecialchars($product['badge']); ?></span><?php endif; ?>
      <header class="shop-header"><h1><?php echo $name; ?></h1></header>
      <?php if ($product['brand'] !== ''): ?><p class="shop-card-brand"><?php echo htmlspecialchars($product['brand']); ?></p><?php endif; ?>

      <div class="shop-price shop-price-large" aria-live="polite">
        <span class="shop-price-now" data-shop-text="price"><?php echo htmlspecialchars($chosen['price']); ?></span>
        <s data-shop-text="regular"<?php echo $chosen['regular'] === '' ? ' hidden' : ''; ?>><?php echo htmlspecialchars($chosen['regular']); ?></s>
        <span class="shop-badge shop-badge-sale" data-shop-text="until"<?php echo $chosen['until'] === '' ? ' hidden' : ''; ?>><?php echo htmlspecialchars($chosen['until']); ?></span>
        <span class="shop-card-none" data-shop-none<?php echo $chosen['price'] === '' ? '' : ' hidden'; ?>><?php echo $t('no_price'); ?></span>
      </div>

      <?php if ($multiple): ?>
      <div class="shop-options" data-shop-options hidden>
        <?php foreach ($product['options'] as $i => $option): $used = array_unique(array_map(static fn(array $offer): string => $offer['values'][$i], $offers)); ?>
        <fieldset>
          <legend><?php echo htmlspecialchars($option['name']); ?></legend>
          <?php foreach (array_values(array_intersect($option['values'], $used)) as $value): ?>
          <label><input type="radio" name="option-<?php echo $i; ?>" value="<?php echo htmlspecialchars($value); ?>"<?php echo $value === $chosen['values'][$i] ? ' checked' : ''; ?>><span><?php echo htmlspecialchars($value); ?></span></label>
          <?php endforeach; ?>
        </fieldset>
        <?php endforeach; ?>
      </div>
      <noscript>
        <ul class="shop-variants">
          <?php foreach ($offers as $offer): ?><li><a href="<?php echo htmlspecialchars("{$page}?variant=" . rawurlencode($offer['code'])); ?>" rel="nofollow"<?php echo $offer === $chosen ? ' aria-current="true"' : ''; ?>><?php echo htmlspecialchars($offer['name']); ?></a> <?php echo htmlspecialchars($offer['price']); ?></li><?php endforeach; ?>
        </ul>
      </noscript>
      <script type="application/json" data-shop-variants><?php echo \App\Modules\Shop\StructuredData::json($offers); ?></script>
      <?php endif; ?>

      <div class="shop-where" data-shop-where<?php echo $chosen['links'] === [] ? ' hidden' : ''; ?>>
        <h2><?php echo $t('buy_at'); ?></h2>
        <div class="shop-links" data-shop-links>
          <?php foreach ($chosen['links'] as $link): ?>
          <a class="shop-channel shop-channel-<?php echo htmlspecialchars($link['slug']); ?>" href="<?php echo htmlspecialchars($link['url']); ?>" data-channel="<?php echo htmlspecialchars($link['channel']); ?>" target="_blank" rel="nofollow noopener"><span><?php echo htmlspecialchars($link['name']); ?></span><small><?php echo htmlspecialchars($link['price']); ?></small><i class="pi pi-external-link" aria-hidden="true"></i></a>
          <?php endforeach; ?>
        </div>
        <template data-shop-link><a class="shop-channel" target="_blank" rel="nofollow noopener"><span></span><small></small><i class="pi pi-external-link" aria-hidden="true"></i></a></template>
        <?php if ($settings['shop_note'] !== ''): ?><p class="shop-note"><?php echo htmlspecialchars($settings['shop_note']); ?></p><?php endif; ?>
      </div>

      <div class="shop-actions">
        <?php if ($chosen['ask'] !== ''): ?><a class="shop-btn shop-btn-plain" href="<?php echo htmlspecialchars($chosen['ask']); ?>" data-shop-ask rel="nofollow"><i class="pi pi-envelope" aria-hidden="true"></i> <?php echo $t('ask'); ?></a><?php endif; ?>
        <button type="button" class="shop-btn shop-btn-plain" data-shop-compare="<?php echo htmlspecialchars($product['slug']); ?>" aria-pressed="false" hidden><i class="pi pi-layers" aria-hidden="true"></i> <?php echo $t('compare'); ?></button>
      </div>
    </div>
  </div>

  <?php if (trim($product['description']) !== ''): ?>
  <section class="shop-section shop-text">
    <h2><?php echo $t('description'); ?></h2>
    <p><?php echo nl2br(htmlspecialchars(trim($product['description']))); ?></p>
  </section>
  <?php endif; ?>

  <?php if ($byCode || $product['specifications'] !== [] || array_filter(array_column($offers, 'weight')) || array_filter(array_column($offers, 'size'))): ?>
  <section class="shop-section shop-text">
    <h2><?php echo $t('details'); ?></h2>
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

  <?php if ($related !== []): ?>
  <section class="shop-section">
    <h2><?php echo $t('related'); ?></h2>
    <div class="shop-grid"><?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_cards', ['items' => $related, 't' => $t]); ?></div>
  </section>
  <?php endif; ?>
  <section class="shop-section" data-shop-recent="<?php echo htmlspecialchars($tools['cards']); ?>" hidden>
    <h2><?php echo $t('recent'); ?></h2>
    <div class="shop-grid"></div>
  </section>
  <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_tools', ['tools' => $tools, 't' => $t]); ?>
</div>
