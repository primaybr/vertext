<?php if (trim($product['description']) !== ''): ?>
<section class="container shop-section shop-text">
  <h2><?php echo htmlspecialchars($block['headline']) ?: $t('description'); ?></h2>
  <p><?php echo nl2br(htmlspecialchars(trim($product['description']))); ?></p>
</section>
<?php endif; ?>
