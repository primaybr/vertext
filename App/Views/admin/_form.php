<?php
/* A form for a modal, described by CrudController::ask() */
$e = static fn(mixed $value): string => htmlspecialchars((string) $value);
?>
<form method="POST" action="<?php echo $e($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
  <?php if ($intro !== ''): ?><p><?php echo $e($intro); ?></p><?php endif; ?>
  <div class="row g-3">
    <?php $first = true; foreach ($fields as $name => $field):
        $type  = $field['type'] ?? 'text';
        $id    = 'ef-' . str_replace('_', '-', $name);
        $value = $field['value'] ?? '';
        $extra = '';
        foreach ($field['attrs'] ?? [] as $attr => $setting) { $extra .= $setting === true ? " {$attr}" : ($setting === false ? '' : " {$attr}=\"{$e($setting)}\""); }
        if ($type === 'heading') { ?>
    <div class="col-12"><h3 class="vtx-form-heading"><?php echo $e($field['label']); ?></h3><?php if (!empty($field['help'])): ?><div class="vtx-help"><?php echo $e($field['help']); ?></div><?php endif; ?></div>
    <?php continue; }
        if ($first && $type !== 'date') { $extra .= ' autofocus'; }
        $first = false;
    ?>
    <div class="vtx-field <?php echo $field['col'] ?? 'col-12'; ?>">
      <?php if ($type === 'check'): ?>
      <div class="vtx-field-check">
        <input type="checkbox" class="form-check-input" id="<?php echo $id; ?>" name="<?php echo $name; ?>" value="1"<?php echo $value ? ' checked' : ''; ?>>
        <label for="<?php echo $id; ?>"><?php echo $e($field['label']); ?></label>
      </div>
      <?php elseif ($type === 'checks'): ?>
      <span class="vtx-label"><?php echo $e($field['label']); ?></span>
      <div class="d-flex flex-wrap gap-3">
        <?php $n = 0; foreach ($field['options'] as $key => $label): $n++; ?>
        <div class="vtx-field-check">
          <input type="checkbox" class="form-check-input" id="<?php echo "{$id}-{$n}"; ?>" name="<?php echo $name; ?>[]" value="<?php echo $e($key); ?>"<?php echo in_array((string) $key, (array) $value, true) ? ' checked' : ''; ?>>
          <label for="<?php echo "{$id}-{$n}"; ?>"><?php echo $e($label); ?></label>
        </div>
        <?php endforeach; ?>
      </div>
      <?php elseif ($type === 'images'): ?>
      <span class="vtx-label"><?php echo $e($field['label']); ?></span>
      <div class="vtx-media-list" data-vtx-media-list data-name="<?php echo $name; ?>[]" data-max="<?php echo (int) ($field['max'] ?? 1); ?>">
        <input type="hidden" name="<?php echo $name; ?>[]" value="">
        <?php foreach ($value ?: [] as $picture): ?>
        <div class="vtx-media-list-item" data-media-item>
          <img src="<?php echo $e($picture['thumbnail_url']); ?>" alt="<?php echo $e($picture['alt']); ?>">
          <input type="hidden" name="<?php echo $name; ?>[]" value="<?php echo $e($picture['id']); ?>">
        </div>
        <?php endforeach; ?>
        <button type="button" class="vtx-media-list-add" data-media-add><i class="pi pi-plus"></i> <?php echo ($field['max'] ?? 1) > 1 ? 'Add' : 'Choose'; ?></button>
      </div>
      <?php else: ?>
      <label class="vtx-label" for="<?php echo $id; ?>"><?php echo $e($field['label']); ?><?php if (!empty($field['attrs']['required'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
      <?php if ($type === 'select'): ?>
      <select class="form-select" id="<?php echo $id; ?>" name="<?php echo $name; ?>" data-vtx-select<?php echo !empty($field['searchable']) ? ' data-searchable' : ''; ?><?php echo isset($field['ajax']) ? ' data-searchable data-ajax-url="' . $e($baseUrl . $field['ajax']) . '"' : ''; ?>>
        <?php foreach ($field['options'] ?? [] as $key => $label): ?>
        <option value="<?php echo $e($key); ?>"<?php echo (string) $key === (string) $value ? ' selected' : ''; ?>><?php echo $e($label); ?></option>
        <?php endforeach; ?>
      </select>
      <?php elseif ($type === 'textarea'): ?>
      <textarea class="form-control" id="<?php echo $id; ?>" name="<?php echo $name; ?>" rows="<?php echo $field['rows'] ?? 3; ?>"<?php echo $extra; ?>><?php echo $e($value); ?></textarea>
      <?php else: ?>
      <input class="form-control" type="<?php echo $type; ?>" id="<?php echo $id; ?>" name="<?php echo $name; ?>" value="<?php echo $e($value); ?>"<?php echo $extra; ?>>
      <?php endif; ?>
      <?php endif; ?>
      <?php if (!empty($field['help'])): ?><div class="vtx-help"><?php echo $e($field['help']); ?></div><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="d-flex justify-content-end gap-2 mt-3">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm"><?php echo $e($submit); ?></button>
  </div>
</form>
