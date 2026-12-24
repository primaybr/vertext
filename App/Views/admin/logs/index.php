<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-file me-2 text-primary"></i>Error Logs</h1>
    <p class="vtx-page-desc">Application and PHP error logs from the <code>Logs/</code> folder, newest entries first.</p>
  </div>
  <?php if (!empty($files)): ?>
  <form method="POST" action="{{baseUrl}}/admin/logs/clear" data-confirm
        data-confirm-title="Clear all logs"
        data-confirm-message="Clear every log file? This cannot be undone."
        data-confirm-label="Clear all">
    <input type="hidden" name="csrf_token" value="{{csrf_token}}">
    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="pi pi-trash me-1"></i>Clear all logs</button>
  </form>
  <?php endif; ?>
</div>

<?php if ($selected === null): ?>
<div class="vtx-panel">
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-file"></i></div>
    <div class="vtx-empty-title">No log files</div>
    <div class="vtx-empty-desc">Nothing has been written to Logs/ yet.</div>
  </div>
</div>
<?php else: ?>
<div class="vtx-logs">

  <nav class="vtx-panel vtx-logs-files" aria-label="Log files">
    <?php foreach ($files as $file): ?>
    <a href="{{baseUrl}}/admin/logs?file=<?php echo urlencode($file['name']); ?>"
       class="vtx-logs-file<?php echo $selected['name'] === $file['name'] ? ' active' : ''; ?>">
      <span class="vtx-logs-file-name"><?php echo htmlspecialchars($file['name']); ?></span>
      <span class="vtx-logs-file-meta"><?php echo number_format($file['size'] / 1024, 1); ?> KB &middot; <?php echo date('M j, H:i', $file['modified']); ?></span>
    </a>
    <?php endforeach; ?>
  </nav>

  <div>
    <form method="GET" action="{{baseUrl}}/admin/logs" class="vtx-logs-filter">
      <input type="hidden" name="file" value="<?php echo htmlspecialchars($selected['name']); ?>">
      <input class="form-control form-control-sm" type="search" name="q" aria-label="Filter lines"
             value="<?php echo htmlspecialchars($search); ?>" placeholder="Filter lines (e.g. Warning, a file path)">
      <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
    </form>

    <div class="vtx-panel">
      <div class="vtx-panel-head">
        <h2 class="vtx-panel-title"><?php echo htmlspecialchars($selected['name']); ?></h2>
        <form method="POST" action="{{baseUrl}}/admin/logs/clear" data-confirm
              data-confirm-title="Clear log"
              data-confirm-message="Clear <?php echo htmlspecialchars($selected['name']); ?>? This cannot be undone."
              data-confirm-label="Clear">
          <input type="hidden" name="csrf_token" value="{{csrf_token}}">
          <input type="hidden" name="file" value="<?php echo htmlspecialchars($selected['name']); ?>">
          <button type="submit" class="btn btn-outline-danger btn-sm"><i class="pi pi-trash me-1"></i>Clear</button>
        </form>
      </div>

      <?php if (empty($entries)): ?>
      <div class="vtx-empty">
        <div class="vtx-empty-ico"><i class="pi pi-check-circle"></i></div>
        <div class="vtx-empty-title"><?php echo $search !== '' ? 'No matching lines' : 'File is empty'; ?></div>
      </div>
      <?php else: ?>
      <?php foreach ($entries as $entry): ?>
      <div class="vtx-logs-entry <?php echo $entry['severity']; ?>">
        <span class="vtx-logs-time"><?php echo htmlspecialchars($entry['timestamp']); ?></span>
        <span class="vtx-logs-message"><?php echo htmlspecialchars($entry['message']); ?></span>
      </div>
      <?php endforeach; ?>

      <?php if ($totalPages > 1): ?>
      <?php $pageHref = '?' . http_build_query(array_filter(['file' => $selected['name'], 'q' => $search])) . '&page='; ?>
      <div class="vtx-panel-foot d-flex align-items-center justify-content-between">
        <span>Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
        <span>
          <?php if ($page > 1): ?><a href="<?php echo htmlspecialchars($pageHref . ($page - 1)); ?>" class="btn btn-sm btn-outline-secondary">Newer</a><?php endif; ?>
          <?php if ($page < $totalPages): ?><a href="<?php echo htmlspecialchars($pageHref . ($page + 1)); ?>" class="btn btn-sm btn-outline-secondary">Older</a><?php endif; ?>
        </span>
      </div>
      <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>
