<?php use App\Modules\ErpCore\Money; $post = \App\CMS\Auth::can('erp.accounting.post'); $url = $baseUrl . "/admin/erp/accounting/{$side}/" . $contact['id']; $journal = $baseUrl . '/admin/erp/accounting/journals/'; ?>
<div id="erp-items" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi <?php echo $side === 'receivables' ? 'pi-log-in' : 'pi-log-out'; ?> me-2 text-primary"></i><?php echo htmlspecialchars($contact['name']); ?></h1>
      <p class="vtx-page-desc">Open <?php echo $side; ?>: <?php echo htmlspecialchars(Money::withSymbol($total)); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/accounting/<?php echo $side; ?>">All <?php echo ucfirst($side); ?></a>
      <?php if ($post && $canMatch): ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/match" data-form-title="Match Two Items">Match Two Items</button>
      <form id="match-all" method="POST" action="<?php echo htmlspecialchars($url); ?>/match-all" hidden><input type="hidden" name="csrf_token" value="{{csrf_token}}"></form>
      <button type="button" class="btn btn-primary" data-confirm-form="match-all" data-confirm-title="Match with the oldest" data-confirm-message="Match all payments and credits with the items that are due first?"
              data-confirm-label="Match" data-confirm-class="btn-primary" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-link me-1"></i> Match with the Oldest</button>
      <?php endif; ?>
    </div>
  </div>

  <div class="vtx-panel mb-3">
    <?php if ($items === []): ?>
    <div class="vtx-empty"><div class="vtx-empty-ico"><i class="pi pi-check-circle"></i></div><div class="vtx-empty-title">Nothing is open</div></div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Date</th><th>Journal</th><th>Description</th><th>Due</th><th class="erp-num">Amount</th><th class="erp-num">Open</th></tr></thead>
        <tbody>
          <?php foreach ($items as $item): $owed = Money::cmp($item['open'], '0') > 0; ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($item['entry_date'])); ?></td>
            <td class="cell-primary erp-nowrap"><a href="<?php echo htmlspecialchars($journal . $item['journal_id']); ?>"><?php echo htmlspecialchars($item['number']); ?></a></td>
            <td><?php echo htmlspecialchars($item['description']); ?><?php if ($item['reference'] !== ''): ?><div class="cell-muted"><?php echo htmlspecialchars($item['reference']); ?></div><?php endif; ?></td>
            <td class="erp-nowrap"><?php if ($owed): ?><span class="vtx-tag <?php echo $item['days_overdue'] > 0 ? 'error' : 'gray'; ?>"><?php echo date('M j, Y', (int) strtotime($item['due_on'])); ?></span><?php endif; ?></td>
            <td class="erp-num cell-muted"><?php echo htmlspecialchars(($owed ? '' : '-') . Money::format(Money::add($item['debit'], $item['credit']))); ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($item['open'])); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($matches !== []): ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Matched items</h2></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <tbody>
          <?php foreach ($matches as $match): $id = htmlspecialchars($match['id']); ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($match['settled_on'])); ?></td>
            <td class="erp-nowrap"><a href="<?php echo htmlspecialchars($journal . $match['debit_journal']); ?>"><?php echo htmlspecialchars($match['debit_number']); ?></a> with <a href="<?php echo htmlspecialchars($journal . $match['credit_journal']); ?>"><?php echo htmlspecialchars($match['credit_number']); ?></a></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($match['amount'])); ?></td>
            <td>
              <?php if ($post && !$match['is_reversal']): ?>
              <div class="cell-actions">
                <form id="undo-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/erp/accounting/matches/<?php echo $id; ?>/undo" hidden><input type="hidden" name="csrf_token" value="{{csrf_token}}"></form>
                <button type="button" class="vtx-icon-btn" title="Undo" data-confirm-form="undo-<?php echo $id; ?>" data-confirm-title="Undo match" data-confirm-message="Both items are open again afterwards."
                        data-confirm-label="Undo" data-confirm-class="btn-primary" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-unlink"></i></button>
              </div>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>
