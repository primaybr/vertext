<?php $slides = array_values(array_filter($block['items'], static fn(array $slide): bool => $slide['image'] . $slide['headline'] . $slide['text'] !== '')); ?>
<section class="container shop-section shop-slider shop-text-<?php echo $block['side']; ?>" data-shop-slider aria-roledescription="carousel" aria-label="<?php echo htmlspecialchars($slides[0]['headline']) ?: $t('slider'); ?>">
  <div class="shop-slides" data-shop-slides tabindex="0" role="group" aria-label="<?php echo $t('slides'); ?>">
    <?php foreach ($slides as $i => $slide): ?>
    <div class="shop-cover<?php echo $slide['image'] === '' ? ' shop-cover-plain' : ''; ?>" role="group" aria-roledescription="slide" aria-label="<?php echo ($i + 1) . ' / ' . count($slides); ?>">
      <?php if ($slide['image'] !== ''): ?><img src="<?php echo htmlspecialchars($slide['image']); ?>" alt=""<?php echo $i === 0 ? ' fetchpriority="high"' : ' loading="lazy"'; ?>><?php endif; ?>
      <?php echo \App\Theme\ThemeEngine::partial('modules/shop/front/_message', ['message' => $slide, 'baseUrl' => $baseUrl]); ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php if (count($slides) > 1): ?>
  <div class="shop-slider-buttons" data-shop-slider-buttons hidden>
    <button type="button" data-shop-slide="-1" aria-label="<?php echo $t('slide_previous'); ?>"><i class="pi pi-chevron-left" aria-hidden="true"></i></button>
    <span data-shop-slide-now aria-live="polite">1 / <?php echo count($slides); ?></span>
    <button type="button" data-shop-slide="1" aria-label="<?php echo $t('slide_next'); ?>"><i class="pi pi-chevron-right" aria-hidden="true"></i></button>
  </div>
  <?php endif; ?>
</section>
