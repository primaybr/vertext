<?php /* Needs $page, $pages, $total, $noun and $query, the other filters of the address */ if ($pages > 1): $pageUrl = static fn(int $to): string => '?' . htmlspecialchars(http_build_query(array_filter($query, static fn($v): bool => $v !== '') + ['page' => $to])); ?>
<div class="vtx-panel-foot d-flex align-items-center justify-content-between">
  <span>Page <?php echo $page; ?> of <?php echo $pages; ?>, <?php echo $total . ' ' . $noun; ?></span>
  <span>
    <?php if ($page > 1): ?><a href="<?php echo $pageUrl($page - 1); ?>" class="btn btn-sm btn-outline-secondary">Previous</a><?php endif; ?>
    <?php if ($page < $pages): ?><a href="<?php echo $pageUrl($page + 1); ?>" class="btn btn-sm btn-outline-secondary">Next</a><?php endif; ?>
  </span>
</div>
<?php endif; ?>
