<?php $slugs = array_column($products, 'slug'); $shop = site_path($baseUrl, '/shop'); ?>
<div class="<?php echo $classes; ?>" data-shop-compare-page><div class="container">
  <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_trail', ['trail' => [[$settings['shop_title'], $shop]], 'here' => __('shop.compare_title'), 'structured' => [], 't' => $t]); ?>
  <header class="shop-header"><h1><?php echo $t('compare_title'); ?></h1></header>
  <?php if ($products === []): ?>
  <p class="shop-empty"><?php echo $t('compare_empty'); ?> <a href="<?php echo htmlspecialchars("{$shop}/products"); ?>"><?php echo $t('all_products'); ?></a></p>
  <?php else: ?>
  <div class="shop-compare" tabindex="0" role="region" aria-label="<?php echo $t('compare_title'); ?>">
    <table>
      <thead>
        <tr><td></td>
          <?php foreach ($products as $item): $rest = array_diff($slugs, [$item['slug']]); ?>
          <th scope="col">
            <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_card', ['item' => $item, 'look' => $look, 't' => $t]); ?>
            <a class="shop-link" href="<?php echo htmlspecialchars($tools['compare'] . ($rest === [] ? '' : '?items=' . implode(',', $rest))); ?>" data-shop-compare-remove="<?php echo htmlspecialchars($item['slug']); ?>" rel="nofollow"><?php echo $t('remove'); ?><span class="shop-hidden"> <?php echo htmlspecialchars($item['name']); ?></span></a>
          </th>
          <?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($facts as $fact): ?>
        <tr><th scope="row"><?php echo htmlspecialchars((string) $fact); ?></th><?php foreach ($products as $item): ?><td><?php echo htmlspecialchars($item['facts'][$fact] ?? '-'); ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div></div>
