<?php foreach ($rows as $row): ?>
<section class="container shop-section">
  <div class="shop-section-head">
    <h2><?php echo htmlspecialchars($row['title']); ?></h2>
    <?php if ($row['url'] !== '' && $row['items'] !== []): ?><a href="<?php echo htmlspecialchars($row['url']); ?>"><?php echo $t('see_all'); ?><span class="shop-hidden">: <?php echo htmlspecialchars($row['title']); ?></span></a><?php endif; ?>
  </div>
  <?php if ($row['items'] === []): ?>
  <p class="shop-empty"><?php echo $t('empty'); ?></p>
  <?php else: ?>
  <div class="shop-grid<?php echo $block['layout'] === 'row' ? ' shop-grid-row' : ''; ?>"><?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_cards', ['items' => $row['items'], 'look' => $look, 't' => $t]); ?></div>
  <?php endif; ?>
</section>
<?php endforeach; ?>
