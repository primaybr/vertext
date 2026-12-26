<?php
$check = static function (string $name, string $value, string $label, bool $checked): void { ?>
  <label class="shop-check"><input type="checkbox" name="<?php echo $name; ?>" value="<?php echo htmlspecialchars($value); ?>"<?php echo $checked ? ' checked' : ''; ?>> <span><?php echo htmlspecialchars($label); ?></span></label>
<?php };
$amount  = static fn(?string $value): string => $value === null ? '' : htmlspecialchars(\App\CMS\Money::plain($value));
$canSort = $total > 1 || $chosen !== [];
$hasPick = count($facets['brands']) > 1 || $filters['brands'] !== [] || $facets['options'] !== [] || $facets['min'] !== $facets['max'] || $facets['sale'];
?>
<div class="container shop">
  <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_trail', ['trail' => $trail, 'here' => $title, 'structured' => $structured, 't' => $t]); ?>
  <header class="shop-header">
    <?php if ($picture !== null): ?><img src="<?php echo htmlspecialchars($picture['medium_url']); ?>" alt=""><?php endif; ?>
    <div>
      <h1><?php echo htmlspecialchars($title); ?></h1>
      <?php if ($text !== ''): ?><p><?php echo nl2br(htmlspecialchars($text)); ?></p><?php endif; ?>
    </div>
  </header>

  <?php if ($categories !== []): ?>
  <nav class="shop-pills" aria-label="<?php echo $t('categories'); ?>">
    <?php foreach ($categories as $category): ?><a href="<?php echo htmlspecialchars($category['url']); ?>"><?php echo htmlspecialchars($category['name']); ?> <small><?php echo $category['total']; ?></small></a><?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <form class="shop-list" action="<?php echo htmlspecialchars($url); ?>" method="GET" data-shop-filter>
    <?php if ($hasPick || $chosen !== []): ?>
    <details class="shop-filters" data-shop-filters>
      <summary><i class="pi pi-filter" aria-hidden="true"></i> <?php echo $t('filter'); ?><?php if ($chosen !== []): ?> (<?php echo count($chosen); ?>)<?php endif; ?></summary>
      <div class="shop-filters-body">
        <fieldset>
          <legend><?php echo $t('search'); ?></legend>
          <input type="search" name="q" maxlength="100" value="<?php echo htmlspecialchars($filters['q']); ?>" aria-label="<?php echo $t('search_placeholder'); ?>">
        </fieldset>
        <?php if ($facets['sale'] || $filters['sale']) { $check('sale', '1', __('shop.on_sale'), $filters['sale']); } ?>
        <?php if ($facets['min'] !== $facets['max'] || $filters['min'] !== null || $filters['max'] !== null): ?>
        <fieldset>
          <legend><?php echo $t('price'); ?></legend>
          <div class="shop-range">
            <input type="text" inputmode="decimal" name="min" value="<?php echo $amount($filters['min']); ?>" placeholder="<?php echo $amount($facets['min']); ?>" aria-label="<?php echo $t('lowest_price'); ?>">
            <span aria-hidden="true">-</span>
            <input type="text" inputmode="decimal" name="max" value="<?php echo $amount($filters['max']); ?>" placeholder="<?php echo $amount($facets['max']); ?>" aria-label="<?php echo $t('highest_price'); ?>">
          </div>
        </fieldset>
        <?php endif; ?>
        <?php if (count($facets['brands']) > 1 || $filters['brands'] !== []): ?>
        <fieldset>
          <legend><?php echo $t('brand'); ?></legend>
          <div class="shop-checks"><?php foreach (array_unique([...array_map(strval(...), array_keys($facets['brands'])), ...$filters['brands']]) as $brand) { $check('brand[]', $brand, $brand, in_array($brand, $filters['brands'], true)); } ?></div>
        </fieldset>
        <?php endif; ?>
        <?php foreach ($facets['options'] as $name => $values): ?>
        <fieldset>
          <legend><?php echo htmlspecialchars((string) $name); ?></legend>
          <div class="shop-checks"><?php foreach (array_map(strval(...), array_keys($values)) as $value) { $check('option[]', "{$name}:{$value}", $value, in_array($value, $filters['options'][$name] ?? [], true)); } ?></div>
        </fieldset>
        <?php endforeach; ?>
        <button type="submit" class="shop-btn"><?php echo $t('apply'); ?></button>
      </div>
    </details>
    <?php endif; ?>

    <div class="shop-results">
      <div class="shop-bar">
        <p role="status"><?php echo $t($total === 1 ? 'count_one' : 'count', ['count' => $total]); ?></p>
        <?php if ($canSort): ?>
        <label class="shop-sort"><?php echo $t('sort'); ?>
          <select name="sort" data-shop-sort>
            <?php foreach ($sorts as $sort): ?><option value="<?php echo $sort; ?>"<?php echo $sort === $filters['sort'] ? ' selected' : ''; ?>><?php echo $t('sort_' . ($sort === '' ? 'chosen' : str_replace('-', '_', $sort))); ?></option><?php endforeach; ?>
          </select>
        </label>
        <noscript><button type="submit" class="shop-btn"><?php echo $t('apply'); ?></button></noscript>
        <?php endif; ?>
      </div>
      <?php if ($chosen !== []): ?>
      <div class="shop-pills shop-chosen">
        <?php foreach ($chosen as [$label, $without]): ?><a href="<?php echo htmlspecialchars($without); ?>" rel="nofollow"><span class="shop-hidden"><?php echo $t('remove'); ?> </span><?php echo htmlspecialchars($label); ?> <i class="pi pi-times" aria-hidden="true"></i></a><?php endforeach; ?>
        <a class="shop-clear" href="<?php echo htmlspecialchars($url); ?>"><?php echo $t('clear_all'); ?></a>
      </div>
      <?php endif; ?>

      <?php if ($items === []): ?>
      <p class="shop-empty"><?php echo $t($chosen === [] ? 'empty' : 'nothing_found'); ?></p>
      <?php else: ?>
      <h2 class="shop-hidden"><?php echo $t('products'); ?></h2>
      <div class="shop-grid"><?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_cards', ['items' => $items, 't' => $t]); ?></div>
      <?php endif; ?>

      <?php if ($pages > 1): $page = $filters['page']; ?>
      <nav class="shop-pages" aria-label="<?php echo $t('pages'); ?>">
        <?php if ($page > 1): ?><a href="<?php echo htmlspecialchars($to(['page' => $page - 1])); ?>" rel="prev"><?php echo $t('previous'); ?></a><?php endif; ?>
        <?php $last = 0; foreach (range(1, $pages) as $number): if ($number !== 1 && $number !== $pages && abs($number - $page) > 1) { continue; } ?>
        <?php if ($number > $last + 1): ?><span aria-hidden="true">...</span><?php endif; $last = $number; ?>
        <?php if ($number === $page): ?><span class="shop-page-now" aria-current="page"><?php echo $number; ?></span><?php else: ?><a href="<?php echo htmlspecialchars($to(['page' => $number])); ?>"><?php echo $number; ?></a><?php endif; ?>
        <?php endforeach; ?>
        <?php if ($page < $pages): ?><a href="<?php echo htmlspecialchars($to(['page' => $page + 1])); ?>" rel="next"><?php echo $t('next'); ?></a><?php endif; ?>
      </nav>
      <?php endif; ?>
    </div>
  </form>
  <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_tools', ['tools' => $tools, 't' => $t]); ?>
</div>
