<?php if ($document['status'] === 'reversed'): ?>
<div class="vtx-alert vtx-alert-warning mb-3">Reversed on <?php echo date('M j, Y', (int) strtotime($document['reversed_on'])); ?>: <?php echo htmlspecialchars($document['reversal_reason']); ?></div>
<?php endif; ?>
