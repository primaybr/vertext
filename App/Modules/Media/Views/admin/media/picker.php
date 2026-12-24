<?php
// Media Picker partial - loaded via CRUD form modal
// Behaviour (selection, search, paging, upload) lives in vtx-media-picker.js -
// the admin CSP blocks inline scripts. On image click it calls
// window.__vtxMediaPickerCallback(url, id, thumbnailUrl).
$pickerUrl = rtrim((string) $baseUrl, '/') . '/admin/media/picker';
$pageUrl   = static fn(int $p): string => $pickerUrl . '?' . http_build_query([
    'page' => $p, 'search' => $search ?? '', 'folder' => $folder ?? '', 'selected' => $selectedId ?? '',
]);
?>
<div class="vtx-media-picker-wrap" data-picker-url="<?php echo htmlspecialchars($pickerUrl); ?>" data-selected="<?php echo htmlspecialchars($selectedId ?? ''); ?>">

  <!-- Search -->
  <div class="vtx-media-picker-search">
    <input class="form-control form-control-sm" type="search" id="vtx-picker-search"
           placeholder="Search…" value="<?php echo htmlspecialchars($search ?? ''); ?>"
           autocomplete="off">
    <?php if (!empty($folders)): ?>
    <select class="form-select form-select-sm" id="vtx-picker-folder" style="width:auto;max-width:160px;">
      <option value="">All folders</option>
      <option value="unfiled" <?php echo ($folder ?? '') === 'unfiled' ? 'selected' : ''; ?>>Unfiled</option>
      <?php foreach ($folders as $fld): ?>
      <option value="<?php echo $fld['id']; ?>" <?php echo ($folder ?? '') === $fld['id'] ? 'selected' : ''; ?>>
        <?php echo htmlspecialchars($fld['name']); ?>
      </option>
      <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <div id="vtx-picker-upload-wrap">
      <div data-vtx-upload
           data-url="<?php echo htmlspecialchars($baseUrl); ?>/admin/media/upload"
           data-csrf="<?php echo htmlspecialchars($csrf_token ?? ''); ?>"
           data-accept="image/*"
           data-max-mb="5"
           class="vtx-picker-upload-zone">
        <i class="pi pi-plus"></i> Upload
      </div>
    </div>
  </div>

  <!-- Grid -->
  <div class="vtx-media-picker-grid" id="vtx-picker-grid">
    <?php if (empty($files)): ?>
    <div class="vtx-empty" style="padding:2rem;grid-column:1/-1;text-align:center;">
      <div class="vtx-empty-ico"><i class="pi pi-image"></i></div>
      <div class="vtx-empty-title" style="font-size:.875rem;">No media files yet</div>
    </div>
    <?php else: ?>
    <?php foreach ($files as $f):
          $isSelected = (string)$f['id'] === (string)($selectedId ?? '');
    ?>
    <div class="vtx-picker-item <?php echo $isSelected ? 'selected' : ''; ?>"
         data-id="<?php echo $f['id']; ?>"
         data-url="<?php echo htmlspecialchars($f['url']); ?>"
         data-thumbnail-url="<?php echo htmlspecialchars($f['thumbnail_url']); ?>"
         title="<?php echo htmlspecialchars($f['original_name']); ?>"
         role="button" tabindex="0">
      <img src="<?php echo htmlspecialchars($f['thumbnail_url']); ?>"
           alt="<?php echo htmlspecialchars($f['alt_text'] ?? $f['original_name']); ?>"
           loading="lazy">
      <?php if ($isSelected): ?>
      <div class="vtx-picker-check"><i class="pi pi-check-circle"></i></div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Pagination -->
  <?php if (($pages ?? 1) > 1): ?>
  <div class="vtx-media-picker-pager">
    <?php if ($page > 1): ?>
    <a href="<?php echo htmlspecialchars($pageUrl($page - 1)); ?>"
       class="btn btn-outline-secondary btn-sm vtx-picker-page-link">&laquo; Prev</a>
    <?php endif; ?>
    <span style="font-size:.8125rem;color:var(--ps-text-muted);">Page <?php echo $page; ?> of <?php echo $pages; ?></span>
    <?php if ($page < $pages): ?>
    <a href="<?php echo htmlspecialchars($pageUrl($page + 1)); ?>"
       class="btn btn-outline-secondary btn-sm vtx-picker-page-link">Next &raquo;</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

</div>
