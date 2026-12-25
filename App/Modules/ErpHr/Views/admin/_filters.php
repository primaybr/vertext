<?php /* Day or month and department above a list: $path, $input [type, name, value], $departments, $department */ ?>
<div class="vtx-panel mb-3">
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}<?php echo $path; ?>" class="d-flex flex-wrap align-items-center gap-2">
      <input class="form-control form-control-sm erp-date" type="<?php echo $input[0]; ?>" name="<?php echo $input[1]; ?>" value="<?php echo htmlspecialchars($input[2]); ?>" aria-label="<?php echo ucfirst($input[1]); ?>">
      <div class="erp-grow">
        <select class="form-select form-select-sm" name="department" data-vtx-select aria-label="Department">
          <?php foreach ($departments as $key => $label): ?><option value="<?php echo htmlspecialchars((string) $key); ?>" <?php echo (string) $key === $department ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option><?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-outline-secondary btn-sm">Show</button>
    </form>
  </div>
</div>
