<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-chart-bar me-2 text-primary"></i>Shop Reports</h1>
    <p class="vtx-page-desc">How often products are seen, and how often visitors go on to a marketplace. Sales there are not known here.</p>
  </div>
  <a class="btn btn-outline-secondary" href="?days=<?php echo $days; ?>&amp;export=csv"><i class="pi pi-download me-1"></i> CSV</a>
</div>

<div class="vtx-stats mb-3">
  <div class="vtx-stat"><div class="vtx-stat-val"><?php echo $views; ?></div><div class="vtx-stat-lbl">Product views</div></div>
  <div class="vtx-stat"><div class="vtx-stat-val"><?php echo $clicks; ?></div><div class="vtx-stat-lbl">Marketplace clicks</div></div>
  <div class="vtx-stat"><div class="vtx-stat-val"><?php echo $views === 0 ? '-' : round($clicks / $views * 100, 1) . '%'; ?></div><div class="vtx-stat-lbl">Clicks per view</div></div>
</div>

<div class="vtx-panel mb-3">
  <div class="vtx-panel-head"><h2 class="vtx-panel-title">To complete</h2></div>
  <div class="vtx-panel-body d-flex flex-wrap gap-4">
    <?php foreach (['no-link' => 'without a marketplace link', 'no-image' => 'without an image', 'no-price' => 'without a price', 'out' => 'not in the shop yet'] as $filter => $label): ?>
    <a href="{{baseUrl}}/admin/shop?filter=<?php echo $filter; ?>"><strong><?php echo $todo[$filter]; ?></strong> <?php echo $label; ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="vtx-panel">
  <div class="vtx-filter-tabs">
    <?php foreach ($periods as $period => $label): ?><a href="?days=<?php echo $period; ?>" class="vtx-filter-tab <?php echo $period === $days ? 'active' : ''; ?>"><?php echo $label; ?></a><?php endforeach; ?>
  </div>
  <?php if ($rows === []): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-chart-bar"></i></div>
    <div class="vtx-empty-title">No visits yet</div>
    <p class="vtx-empty-desc">Your own visits are not counted while you are signed in.</p>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Product</th><th class="text-end">Views</th><th class="text-end">Clicks</th><?php foreach ($channels as $channel): ?><th class="text-end"><?php echo htmlspecialchars($channel['name']); ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
        <tr>
          <td class="cell-primary"><?php echo htmlspecialchars($row['name']); ?><?php if ($row['status'] !== 'published'): ?><span class="vtx-tag gray ms-2">Not in the shop</span><?php endif; ?></td>
          <td class="text-end"><?php echo $row['views']; ?></td>
          <td class="text-end"><?php echo $row['clicks']; ?></td>
          <?php foreach ($channels as $channel): ?><td class="text-end cell-muted"><?php echo $row['by_channel'][$channel['id']] ?? 0; ?></td><?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot><tr><th>Total</th><th class="text-end"><?php echo $views; ?></th><th class="text-end"><?php echo $clicks; ?></th><?php foreach ($totals as $total): ?><th class="text-end"><?php echo $total; ?></th><?php endforeach; ?></tr></tfoot>
    </table>
  </div>
  <?php $noun = 'products'; $query = ['days' => (string) $days]; require dirname(__DIR__, 3) . '/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
