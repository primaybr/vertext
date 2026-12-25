<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-list me-2 text-primary"></i>Document Numbers</h1>
    <p class="vtx-page-desc">A document gets its number when it is confirmed, so there are no gaps and no duplicates.</p>
  </div>
</div>

<div class="vtx-panel" id="erp-sequences" data-ajax-refreshable>
  <?php if (empty($sequences)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-list"></i></div>
    <div class="vtx-empty-title">No numbered documents yet</div>
    <div class="vtx-empty-desc">They appear here when you install a module that issues documents, such as sales or purchasing.</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Document</th><th>Pattern</th><th>Counting restarts</th><th>Next today</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($sequences as $sequence): ?>
        <tr>
          <td class="cell-primary"><?php echo htmlspecialchars($sequence['name']); ?></td>
          <td><code><?php echo htmlspecialchars($sequence['pattern']); ?></code></td>
          <td class="cell-muted"><?php echo ['never' => 'Never', 'year' => 'Every year', 'month' => 'Every month'][$sequence['reset_every']]; ?></td>
          <td><?php echo htmlspecialchars($sequence['next']); ?></td>
          <td>
            <div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/erp/sequences/<?php echo htmlspecialchars($sequence['id']); ?>/form" data-form-title="<?php echo htmlspecialchars($sequence['name']); ?>"><i class="pi pi-edit"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
