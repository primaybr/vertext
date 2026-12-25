<?php /* Needs $path, $panel, $search, $placeholder and $keep, the other filters as name => value */ ?>
<div class="vtx-panel mb-3">
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}/admin/erp/purchasing<?php echo $path; ?>" data-ajax-panel="<?php echo $panel; ?>" class="d-flex gap-2">
      <?php foreach ($keep as $name => $value): ?><input type="hidden" name="<?php echo $name; ?>" value="<?php echo htmlspecialchars($value); ?>"><?php endforeach; ?>
      <input class="form-control form-control-sm" type="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="<?php echo $placeholder; ?>" aria-label="Search">
      <button type="submit" class="btn btn-outline-secondary btn-sm">Search</button>
    </form>
  </div>
</div>
