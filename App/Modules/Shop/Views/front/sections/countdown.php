<?php $until = strtotime($block['until']); ?>
<section class="container shop-section" data-shop-countdown="<?php echo date('c', $until); ?>">
  <div class="shop-countdown">
    <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_message', ['message' => $block, 'baseUrl' => $baseUrl]); ?>
    <p class="shop-countdown-date" data-shop-countdown-date><?php echo $t('sale_until', ['date' => \App\CMS\I18n::date($until) . ', ' . date('H:i', $until)]); ?></p>
    <dl class="shop-countdown-time" data-shop-countdown-time role="timer" hidden>
      <?php foreach (['days', 'hours', 'minutes', 'seconds'] as $unit): ?><div><dt><?php echo $t($unit); ?></dt><dd data-unit="<?php echo $unit; ?>">0</dd></div><?php endforeach; ?>
    </dl>
  </div>
</section>
