<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-map me-2 text-primary"></i>Sitemap Settings</h1>
    <p class="vtx-page-desc">Control what's included in <code>/sitemap.xml</code> and <code>/robots.txt</code>.</p>
  </div>
</div>

<div class="vtx-panel" style="max-width:680px;">
  <form method="POST" action="{{baseUrl}}/admin/sitemap/settings/save" data-ajax-form>
    <input type="hidden" name="csrf_token" value="{{csrf_token}}">

    <div class="vtx-panel-head"><span class="vtx-panel-title">Include in Sitemap</span></div>
    <div class="vtx-panel-body">

      <?php foreach ($sources as $slug => $label): $key = 'sitemap_include_' . $slug; ?>
      <div class="vtx-field-check mb-3">
        <input class="form-check-input" type="checkbox" id="<?php echo $key; ?>" name="<?php echo $key; ?>" value="1"<?php echo ($settings[$key] ?? '1') !== '0' ? ' checked' : ''; ?>>
        <label for="<?php echo $key; ?>"><?php echo htmlspecialchars($label); ?></label>
      </div>
      <?php endforeach; ?>
      <?php if ($sources === []): ?>
      <p class="vtx-help">No enabled module has content for the sitemap.</p>
      <?php endif; ?>

    </div>

    <div class="vtx-panel-head" style="border-top:1px solid var(--ps-border);"><span class="vtx-panel-title">robots.txt</span></div>
    <div class="vtx-panel-body">

      <div class="vtx-field mb-2">
        <label class="vtx-label" for="robots_extra_disallow">Extra Disallow paths</label>
        <textarea class="form-control" id="robots_extra_disallow" name="robots_extra_disallow"
                  rows="4" placeholder="/private/&#10;/drafts/"><?php echo htmlspecialchars($settings['robots_extra_disallow'] ?? ''); ?></textarea>
        <div class="vtx-help">One path per line. <code>Disallow: /admin/</code> is always included automatically.</div>
      </div>

    </div>

    <div class="vtx-panel-foot" style="display:flex;justify-content:flex-end;gap:.5rem;">
      <button type="submit" class="btn btn-primary">Save Settings</button>
    </div>
  </form>
</div>
