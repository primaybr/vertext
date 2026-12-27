<?php
$e      = static fn(string $text): string => htmlspecialchars($text);
$name   = $context['name'];
$isSite = $name === \App\Modules\ThemeCustomizer\Contexts::SITE;
$single = $settings['single'] ?? false;
$tags   = ['draft' => ['warning', 'Draft, not published'], 'published' => ['success', 'Published'], 'default' => ['gray', 'Not changed yet']];
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-palette me-2 text-primary"></i><?php echo $isSite ? 'Theme Customizer' : $e($context['label']) . ' Customizer'; ?></h1>
    <p class="vtx-page-desc"><?php echo $isSite ? 'Landing page of the theme ' . $e($theme) . '.' : 'Design the pages of the shop. Visitors see your changes once you publish them.'; ?></p>
  </div>
  <div class="tc-actions">
    <span class="vtx-tag <?php echo $tags[$editing['state']][0]; ?>" id="tc-state"><?php echo $tags[$editing['state']][1]; ?></span>
    <button type="button" class="btn btn-outline-secondary" id="tc-draft">Save Draft</button>
    <button type="button" class="btn btn-primary" id="tc-publish">Publish</button>
  </div>
</div>

<?php if ($isSite && $canStyle) { $tab = 'landing'; include __DIR__ . '/_tabs.php'; } ?>
<?php if (count($context['templates']) > 1): ?>
<nav class="vtx-tc-tabs mb-3" aria-label="Pages">
  <?php foreach ($context['templates'] as $template => $page): ?>
  <a class="vtx-tc-tab<?php echo $template === $current ? ' active' : ''; ?>"<?php echo $template === $current ? ' aria-current="page"' : ''; ?> href="<?php echo $e("{$baseUrl}/admin/theme-customizer/sections/{$name}/{$template}"); ?>"><?php echo $e($page['label']); ?><?php if (($states[$template] ?? '') === 'draft'): ?><span class="tc-dot" title="Has a draft"></span><?php endif; ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if (!$isUsed): ?>
<div class="vtx-alert vtx-alert-warning mb-3">Visitors do not see this page yet. Switch it on under Appearance: "Use this theme's block-based landing page".</div>
<?php endif; ?>

<div class="tc-layout tc-editor" id="tc-editor">
  <div>
    <?php if (!empty($settings['help'])): ?><p class="vtx-help mt-0 mb-3"><?php echo $e($settings['help']); ?></p><?php endif; ?>
    <div id="tc-sections"<?php echo $single ? ' class="vtx-panel"' : ''; ?>></div>
    <?php if (!$single): ?>
    <div class="vtx-empty" id="tc-empty" hidden>
      <div class="vtx-empty-ico"><i class="pi pi-layers"></i></div>
      <div class="vtx-empty-title">No sections yet</div>
      <div class="vtx-empty-desc">Add one to start.</div>
    </div>
    <button type="button" class="btn btn-outline-secondary tc-add" id="tc-add" aria-expanded="false" aria-controls="tc-types"><i class="pi pi-plus me-1"></i>Add Section</button>
    <div class="tc-types" id="tc-types" hidden></div>
    <?php endif; ?>
    <div class="tc-more">
      <button type="button" class="btn btn-link btn-sm" data-form-url="<?php echo $e($editor['base']); ?>/versions" data-form-title="Earlier Versions"><i class="pi pi-history me-1"></i>Versions</button>
      <a class="btn btn-link btn-sm" href="<?php echo $e($editor['base']); ?>/export" title="All pages of this customizer, as they were last saved"><i class="pi pi-download me-1"></i>Export</a>
      <button type="button" class="btn btn-link btn-sm" id="tc-import"><i class="pi pi-upload me-1"></i>Import</button>
      <input type="file" id="tc-import-file" accept=".json,application/json" hidden>
      <button type="button" class="btn btn-link btn-sm text-danger" id="tc-discard"<?php echo $editing['state'] === 'draft' ? '' : ' hidden'; ?>><i class="pi pi-trash me-1"></i>Discard Draft</button>
    </div>
  </div>

  <div class="vtx-panel tc-preview-panel">
    <div class="vtx-panel-head">
      <h2 class="vtx-panel-title"><i class="pi pi-eye"></i> Preview</h2>
      <span class="tc-preview-status" id="tc-status" role="status"></span>
      <?php if (!empty($settings['pages'])): ?>
      <select id="tc-page" class="form-select form-select-sm" data-vtx-select aria-label="Page in the preview">
        <?php foreach ($settings['pages'] as $page => $label): ?><option value="<?php echo $e($page); ?>"><?php echo $e($label); ?></option><?php endforeach; ?>
      </select>
      <?php endif; ?>
      <div class="tc-devices" role="group" aria-label="Width of the preview">
        <?php foreach (['390' => 'Phone', '820' => 'Tablet', '1280' => 'Desktop'] as $width => $label): ?><button type="button" data-tc-width="<?php echo $width; ?>" aria-pressed="<?php echo $label === 'Desktop' ? 'true' : 'false'; ?>"><?php echo $label; ?></button><?php endforeach; ?>
      </div>
    </div>
    <div class="tc-preview-frame-wrap" id="tc-stage">
      <iframe id="tc-frame" src="<?php echo $e($editor['base']); ?>/preview" title="Preview of the page"></iframe>
    </div>
  </div>
</div>
<script type="application/json" id="tc-editor-data"><?php echo json_encode($editor, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); ?></script>
