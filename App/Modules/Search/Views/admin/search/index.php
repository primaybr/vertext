<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-search me-2 text-primary"></i>Search</h1>
    <p class="vtx-page-desc">What visitors can find at /search. The index follows every change on its own.</p>
  </div>
  <?php if (\App\CMS\Auth::can('search.manage')): ?>
  <form method="POST" action="<?php echo $baseUrl; ?>/admin/search/reindex" data-ajax-json id="reindex-form">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token ?? ''); ?>">
    <button type="submit" class="btn btn-primary" id="reindex-btn">
      <i class="pi pi-refresh me-1"></i> Reindex Now
    </button>
  </form>
  <?php endif; ?>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem;margin-bottom:1.5rem;">
  <div class="vtx-panel" style="padding:1.25rem;">
    <div style="font-size:.75rem;color:var(--ps-text-muted);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.5rem;">Total Indexed</div>
    <div style="font-size:2rem;font-weight:700;color:var(--ps-text-primary);"><?php echo number_format($total ?? 0); ?></div>
    <div style="font-size:.8125rem;color:var(--ps-text-muted);">items in index</div>
  </div>
  <?php foreach ($sources as $type => $source): ?>
  <div class="vtx-panel" style="padding:1.25rem;">
    <div style="font-size:.75rem;color:var(--ps-text-muted);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.5rem;"><?php echo htmlspecialchars($source['label']); ?></div>
    <div style="font-size:2rem;font-weight:700;color:var(--ps-text-primary);"><?php echo number_format((int) ($counts[$type] ?? 0)); ?></div>
    <div style="font-size:.8125rem;color:var(--ps-text-muted);">published or scheduled</div>
  </div>
  <?php endforeach; ?>
  <div class="vtx-panel" style="padding:1.25rem;">
    <div style="font-size:.75rem;color:var(--ps-text-muted);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.5rem;">Last Indexed</div>
    <div style="font-size:1.125rem;font-weight:600;color:var(--ps-text-primary);">
      <?php echo $lastIndexed ? date('M d, Y H:i', strtotime($lastIndexed)) : '-'; ?>
    </div>
    <div style="font-size:.8125rem;color:var(--ps-text-muted);">most recent reindex</div>
  </div>
</div>

<div class="vtx-panel">
  <div class="vtx-panel-body" style="padding:1.25rem;">
    <h6 style="margin:0 0 .75rem;font-weight:600;">How it works</h6>
    <ul style="margin:0;padding-left:1.25rem;font-size:.875rem;color:var(--ps-text-muted);line-height:1.75;">
      <li>Every enabled module with searchable content is included. Only what is public right now is found.</li>
      <li>Publishing, editing and deleting update the index at once, and it is rebuilt once a day. <strong>Reindex Now</strong> does that immediately, for example after an import into the database.</li>
      <li>Visitors search at <code><?php echo $baseUrl; ?>/search?q=...</code></li>
      <li>Results are limited to 30 items, grouped by type.</li>
    </ul>
  </div>
</div>
