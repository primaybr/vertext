<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-trash me-2 text-primary"></i>Trash</h1>
    <p class="vtx-page-desc">Restore what was deleted, or remove it for good. Nothing is removed automatically.</p>
  </div>
</div>

<?php if ($current === null): ?>
<div class="vtx-panel">
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-trash"></i></div>
    <div class="vtx-empty-title">No installed module uses the trash</div>
  </div>
</div>
<?php else: ?>
<div class="vtx-panel" id="trash-list" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach ($types as $table => $label): ?>
    <a href="{{baseUrl}}/admin/trash?type=<?php echo $table; ?>" class="vtx-filter-tab <?php echo $table === $current ? 'active' : ''; ?>">
      <?php echo htmlspecialchars($label); ?> <span class="count"><?php echo $counts[$table]; ?></span>
    </a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($items)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-check-circle"></i></div>
    <div class="vtx-empty-title">Nothing here</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Item</th><th>Deleted</th><th>By</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($items as $item): $id = htmlspecialchars($item['id']); $title = htmlspecialchars((string) $item['title']); ?>
        <tr>
          <td><span class="cell-primary"><?php echo $title; ?></span></td>
          <td class="cell-muted"><?php echo date('M j, Y H:i', (int) strtotime($item['deleted_at'])); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($item['deleted_by_name'] ?? '-'); ?></td>
          <td>
            <div class="cell-actions">
              <form id="restore-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/trash/<?php echo $current; ?>/<?php echo $id; ?>/restore" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn" title="Restore"
                      data-confirm-form="restore-<?php echo $id; ?>"
                      data-confirm-title="Restore"
                      data-confirm-message="Restore &quot;<?php echo $title; ?>&quot;? If it was public, it is public again."
                      data-confirm-label="Restore"
                      data-confirm-class="btn-primary"
                      data-confirm-ajax="true" data-confirm-action="refresh">
                <i class="pi pi-history"></i>
              </button>
              <form id="purge-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/trash/<?php echo $current; ?>/<?php echo $id; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete permanently"
                      data-confirm-form="purge-<?php echo $id; ?>"
                      data-confirm-title="Delete permanently"
                      data-confirm-message="Delete &quot;<?php echo $title; ?>&quot; and everything that belongs to it? This cannot be undone."
                      data-confirm-label="Delete permanently"
                      data-confirm-ajax="true" data-confirm-action="refresh">
                <i class="pi pi-trash"></i>
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="vtx-panel-foot d-flex align-items-center justify-content-between">
    <span>
      <?php if ($page > 1): ?><a href="{{baseUrl}}/admin/trash?type=<?php echo $current; ?>&amp;page=<?php echo $page - 1; ?>" class="btn btn-sm btn-outline-secondary">Newer</a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="{{baseUrl}}/admin/trash?type=<?php echo $current; ?>&amp;page=<?php echo $page + 1; ?>" class="btn btn-sm btn-outline-secondary">Older</a><?php endif; ?>
    </span>
    <form id="empty-trash" method="POST" action="{{baseUrl}}/admin/trash/<?php echo $current; ?>/empty" hidden>
      <input type="hidden" name="csrf_token" value="{{csrf_token}}">
    </form>
    <button type="button" class="btn btn-sm btn-outline-danger"
            data-confirm-form="empty-trash"
            data-confirm-title="Empty trash"
            data-confirm-message="Delete all <?php echo $counts[$current]; ?> item(s) under <?php echo htmlspecialchars($types[$current]); ?> permanently? This cannot be undone."
            data-confirm-label="Delete all permanently"
            data-confirm-ajax="true" data-confirm-action="refresh">
      <i class="pi pi-trash me-1"></i> Empty
    </button>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>
