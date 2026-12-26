<div class="shop-compare-bar" data-shop-bar data-url="<?php echo htmlspecialchars($tools['compare']); ?>" data-max="<?php echo $tools['max']; ?>" data-full="<?php echo $t('compare_full', ['max' => $tools['max']]); ?>" role="status" hidden>
  <span data-shop-bar-text data-text="<?php echo $t('compare_count'); ?>"></span>
  <a class="shop-btn" href="<?php echo htmlspecialchars($tools['compare']); ?>" data-shop-bar-link><?php echo $t('compare'); ?></a>
  <button type="button" class="shop-link" data-shop-bar-clear><?php echo $t('clear'); ?></button>
</div>
