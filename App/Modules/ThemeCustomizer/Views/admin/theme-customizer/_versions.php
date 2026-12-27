<?php if ($versions === []): ?>
<p class="mb-0">Nothing has been published here yet. Every version you publish is kept, so that you can go back to it.</p>
<?php else: ?>
<p>Choose a version to make it your draft. Visitors see it once you publish it. The last <?php echo \App\Modules\ThemeCustomizer\Templates::MAX_VERSIONS; ?> are kept.</p>
<table class="vtx-table">
  <thead><tr><th>Published</th><th>By</th><th></th></tr></thead>
  <tbody>
    <?php foreach ($versions as $i => $version): ?>
    <tr>
      <td class="cell-primary"><?php echo htmlspecialchars(date('M j, Y H:i', strtotime($version['created_at']))); ?></td>
      <td class="cell-muted"><?php echo htmlspecialchars($version['author'] ?? '-'); ?></td>
      <td class="text-end">
        <?php if ($i === 0): ?><span class="vtx-tag success">Visitors see this</span><?php else: ?>
        <form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
          <input type="hidden" name="revision" value="<?php echo htmlspecialchars($revision); ?>">
          <input type="hidden" name="version" value="<?php echo htmlspecialchars($version['id']); ?>">
          <button type="submit" class="btn btn-outline-secondary btn-sm">Use as draft</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
