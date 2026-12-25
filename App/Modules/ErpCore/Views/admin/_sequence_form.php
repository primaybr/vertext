<form method="POST" action="<?php echo htmlspecialchars($action); ?>" data-crud-form>
  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
  <div class="vtx-field mb-3">
    <label class="vtx-label" for="seq-pattern">Pattern <span class="text-danger">*</span></label>
    <input class="form-control" type="text" id="seq-pattern" name="pattern" maxlength="60" value="<?php echo htmlspecialchars($sequence['pattern']); ?>" required autofocus>
    <div class="vtx-help">Year <code>&#123;YYYY&#125;</code> or <code>&#123;YY&#125;</code>, month <code>&#123;MM&#125;</code> or <code>&#123;ROMAN&#125;</code>, number <code>&#123;SEQ:5&#125;</code> with at least 5 digits.</div>
  </div>
  <div class="vtx-field">
    <label class="vtx-label" for="seq-reset">Counting restarts</label>
    <?php if ($isUsed): ?>
    <input type="hidden" name="reset_every" value="<?php echo htmlspecialchars($sequence['reset_every']); ?>">
    <?php endif; ?>
    <select class="form-select" id="seq-reset" <?php echo $isUsed ? 'disabled' : 'name="reset_every"'; ?> data-vtx-select>
      <?php foreach (['year' => 'Every year', 'month' => 'Every month', 'never' => 'Never'] as $key => $label): ?>
      <option value="<?php echo $key; ?>" <?php echo $key === $sequence['reset_every'] ? 'selected' : ''; ?>><?php echo $label; ?></option>
      <?php endforeach; ?>
    </select>
    <?php if ($isUsed): ?><div class="vtx-help">Fixed, because numbers have already been issued.</div><?php endif; ?>
  </div>
  <div class="erp-form-foot">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-action="close-modal">Cancel</button>
    <button type="submit" class="btn btn-primary btn-sm">Save</button>
  </div>
</form>
