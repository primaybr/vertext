<?php /* A button that posts to $stepUrl after a question: $step [id, label, icon, button class, title, message] */ [$stepId, $stepLabel, $stepIcon, $stepClass, $stepTitle, $stepMessage] = $step; ?>
<form id="<?php echo $stepId; ?>" method="POST" action="<?php echo htmlspecialchars($stepUrl); ?>" hidden>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
</form>
<button type="button" class="btn <?php echo $stepClass; ?>" data-confirm-form="<?php echo $stepId; ?>" data-confirm-title="<?php echo $stepTitle; ?>" data-confirm-message="<?php echo $stepMessage; ?>"
        data-confirm-label="<?php echo $stepLabel; ?>" data-confirm-class="<?php echo $stepClass === 'btn-primary' ? 'btn-primary' : 'btn-danger'; ?>" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi <?php echo $stepIcon; ?> me-1"></i> <?php echo $stepLabel; ?></button>
