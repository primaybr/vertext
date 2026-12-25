<?php /* An icon button that posts after a question: $drop [id, url, title, message] */ [$dropId, $dropUrl, $dropTitle, $dropMessage] = $drop; ?>
<form id="<?php echo htmlspecialchars($dropId); ?>" method="POST" action="<?php echo htmlspecialchars($dropUrl); ?>" hidden>
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
</form>
<button type="button" class="vtx-icon-btn danger" title="<?php echo $dropTitle; ?>" data-confirm-form="<?php echo htmlspecialchars($dropId); ?>" data-confirm-title="<?php echo $dropTitle; ?>"
        data-confirm-message="<?php echo htmlspecialchars($dropMessage); ?>" data-confirm-label="<?php echo $dropTitle; ?>" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
