<?php
$money = static fn(string $value): string => \App\Modules\ErpCore\Money::isZero($value) ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::format($value));
$sum   = static fn(string $side): string => htmlspecialchars(\App\Modules\ErpCore\Money::format(\App\Modules\ErpCore\Money::add('0', ...array_column($lines, $side))));
$base  = $baseUrl . '/admin/erp/accounting/journals/';
$url   = $base . $journal['id'];
$draft = $journal['status'] === 'draft';
?>
<div id="erp-journal" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-list me-2 text-primary"></i><?php echo htmlspecialchars($journal['number'] ?? 'Draft journal'); ?></h1>
      <p class="vtx-page-desc"><?php echo htmlspecialchars($journal['description']); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/accounting">All Journals</a>
      <?php if ($journal['source_url'] !== ''): ?><a class="btn btn-outline-secondary" href="{{baseUrl}}<?php echo htmlspecialchars($journal['source_url']); ?>">Open Document</a><?php endif; ?>
      <?php if ($draft && \App\CMS\Auth::can('erp.accounting.draft')): ?>
      <form id="journal-delete" method="POST" action="<?php echo htmlspecialchars($url); ?>/delete" hidden>
        <input type="hidden" name="csrf_token" value="{{csrf_token}}">
      </form>
      <button type="button" class="btn btn-outline-secondary" data-confirm-form="journal-delete" data-confirm-title="Delete draft" data-confirm-message="Delete this draft? This cannot be undone."
              data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash me-1"></i> Delete</button>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/form" data-form-title="Edit Draft" data-form-size="modal-xl"><i class="pi pi-edit me-1"></i> Edit</button>
      <?php endif; ?>
      <?php if ($draft && \App\CMS\Auth::can('erp.accounting.post')): ?>
      <form id="journal-post" method="POST" action="<?php echo htmlspecialchars($url); ?>/post" hidden>
        <input type="hidden" name="csrf_token" value="{{csrf_token}}">
      </form>
      <button type="button" class="btn btn-primary" data-confirm-form="journal-post" data-confirm-title="Post journal" data-confirm-message="Post this journal? It cannot be changed afterwards, only reversed."
              data-confirm-label="Post" data-confirm-class="btn-primary" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-check me-1"></i> Post</button>
      <?php endif; ?>
      <?php if ($canReverse && $reversal === null && \App\CMS\Auth::can('erp.accounting.post')): ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/reverse" data-form-title="Reverse Journal" data-form-size="modal-md"><i class="pi pi-history me-1"></i> Reverse</button>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($reversal !== null): ?>
  <div class="vtx-alert vtx-alert-warning mb-3">Reversed by <a href="<?php echo htmlspecialchars($base . $reversal['id']); ?>"><?php echo htmlspecialchars($reversal['number'] ?? 'a draft'); ?></a>.</div>
  <?php elseif ($original !== null): ?>
  <div class="vtx-alert vtx-alert-info mb-3">Reverses <a href="<?php echo htmlspecialchars($base . $original['id']); ?>"><?php echo htmlspecialchars($original['number']); ?></a>.</div>
  <?php endif; ?>

  <div class="vtx-panel">
    <div class="vtx-panel-head">
      <span><?php echo date('M j, Y', (int) strtotime($journal['entry_date'])); ?><?php echo $journal['reference'] !== '' ? ', ' . htmlspecialchars($journal['reference']) : ''; ?></span>
      <?php if ($draft): ?><span class="vtx-tag warning">Draft</span>
      <?php else: ?><span class="cell-muted">Posted <?php echo date('M j, Y H:i', (int) strtotime($journal['posted_at'])); ?><?php echo $journal['posted_by_name'] ? ' by ' . htmlspecialchars($journal['posted_by_name']) : ''; ?></span><?php endif; ?>
    </div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Account</th><th>Contact</th><th>Description</th><th>Due</th><th class="erp-num">Debit</th><th class="erp-num">Credit</th></tr></thead>
        <tbody>
          <?php foreach ($lines as $line): ?>
          <tr>
            <td class="cell-primary"><?php echo htmlspecialchars("{$line['account_code']} {$line['account_name']}"); ?></td>
            <td><?php echo htmlspecialchars($line['contact_name'] ?? ''); ?></td>
            <td class="cell-muted"><?php echo htmlspecialchars($line['description']); ?></td>
            <td class="cell-muted erp-nowrap"><?php echo $line['due_on'] === null ? '' : date('M j, Y', (int) strtotime($line['due_on'])); ?></td>
            <td class="erp-num"><?php echo $money($line['debit']); ?></td>
            <td class="erp-num"><?php echo $money($line['credit']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr class="erp-total"><td colspan="4">Total</td><td class="erp-num"><?php echo $sum('debit'); ?></td><td class="erp-num"><?php echo $sum('credit'); ?></td></tr></tfoot>
      </table>
    </div>
  </div>
</div>
