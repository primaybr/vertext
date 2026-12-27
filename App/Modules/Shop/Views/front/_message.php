<?php if ($message['headline'] . $message['text'] !== '' || ($message['button_text'] !== '' && $message['button_link'] !== '')): ?>
<div class="shop-message">
  <?php if ($message['headline'] !== ''): ?><h2><?php echo htmlspecialchars($message['headline']); ?></h2><?php endif; ?>
  <?php if ($message['text'] !== ''): ?><p><?php echo nl2br(htmlspecialchars($message['text'])); ?></p><?php endif; ?>
  <?php if ($message['button_text'] !== '' && $message['button_link'] !== ''): ?><a class="shop-btn" href="<?php echo htmlspecialchars(\App\Modules\Shop\Customizer::link($baseUrl, $message['button_link'])); ?>"><?php echo htmlspecialchars($message['button_text']); ?></a><?php endif; ?>
</div>
<?php endif; ?>
