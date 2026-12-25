<?php
use App\CMS\Auth;
use App\Modules\ErpCore\Money;
$url      = $baseUrl . '/admin/erp/inventory/documents/' . $document['id'];
$draft    = $document['status'] === 'draft';
$isCount  = $document['kind'] === 'count';
$showCost = $document['kind'] === 'receipt' && $draft;
$total    = Money::add('0', ...array_map(static fn(array $line): string => $line['value'] ?? '0', $lines));
$quantity = static fn(?string $value, array $line): string => $value === null ? '-' : htmlspecialchars(Money::plain($value) . ' ' . $line['unit']);
$columns  = 3 + ($isCount ? 2 : 0) + ($showCost ? 1 : 0);
?>
<div id="erp-stock-document" data-ajax-refreshable>
  <div class="vtx-page-head">
    <div>
      <h1 class="vtx-page-title"><i class="pi pi-refresh me-2 text-primary"></i><?php echo htmlspecialchars($document['number'] ?? "Draft: {$kindLabel}"); ?></h1>
      <p class="vtx-page-desc"><?php echo htmlspecialchars($kindLabel . ($document['note'] === '' ? '' : ": {$document['note']}")); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/inventory/documents">All Movements</a>
      <?php if ($document['journal_id'] !== null && Auth::can('erp.accounting.view')): ?><a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/accounting/journals/<?php echo htmlspecialchars($document['journal_id']); ?>">Open Journal</a><?php endif; ?>
      <?php if ($draft && Auth::can('erp.inventory.draft')): ?>
      <form id="stock-delete" method="POST" action="<?php echo htmlspecialchars($url); ?>/delete" hidden>
        <input type="hidden" name="csrf_token" value="{{csrf_token}}">
      </form>
      <button type="button" class="btn btn-outline-secondary" data-confirm-form="stock-delete" data-confirm-title="Delete draft" data-confirm-message="Delete this draft? This cannot be undone."
              data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash me-1"></i> Delete</button>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/form" data-form-title="Edit Draft" data-form-size="modal-xl"><i class="pi pi-edit me-1"></i> <?php echo $isCount ? 'Enter Quantities' : 'Edit'; ?></button>
      <?php endif; ?>
      <?php if ($draft && Auth::can('erp.inventory.post')): ?>
      <form id="stock-post" method="POST" action="<?php echo htmlspecialchars($url); ?>/post" hidden>
        <input type="hidden" name="csrf_token" value="{{csrf_token}}">
      </form>
      <button type="button" class="btn btn-primary" data-confirm-form="stock-post" data-confirm-title="Post movement" data-confirm-message="Post this? The stock changes and the value is booked. Afterwards it can only be reversed."
              data-confirm-label="Post" data-confirm-class="btn-primary" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-check me-1"></i> Post</button>
      <?php endif; ?>
      <?php if ($document['status'] === 'posted' && Auth::can('erp.inventory.post')): ?>
      <button type="button" class="btn btn-outline-secondary" data-form-url="<?php echo htmlspecialchars($url); ?>/reverse" data-form-title="Reverse Movement" data-form-size="modal-md"><i class="pi pi-history me-1"></i> Reverse</button>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($document['status'] === 'reversed'): ?>
  <div class="vtx-alert vtx-alert-warning mb-3">Reversed on <?php echo date('M j, Y', (int) strtotime($document['reversed_on'])); ?>: <?php echo htmlspecialchars($document['reversal_reason']); ?></div>
  <?php endif; ?>

  <div class="vtx-panel">
    <div class="vtx-panel-head">
      <span><?php echo date('M j, Y', (int) strtotime($document['document_date'])); ?>, <?php echo htmlspecialchars($document['warehouse_name'] . ($document['to_warehouse_name'] === null ? '' : ' to ' . $document['to_warehouse_name'])); ?><?php echo $document['account_code'] === null ? '' : ', ' . htmlspecialchars("{$document['account_code']} {$document['account_name']}"); ?></span>
      <?php if ($draft): ?><span class="vtx-tag warning">Draft</span>
      <?php else: ?><span class="cell-muted">Posted <?php echo date('M j, Y H:i', (int) strtotime($document['posted_at'])); ?><?php echo $document['posted_by_name'] ? ' by ' . htmlspecialchars($document['posted_by_name']) : ''; ?></span><?php endif; ?>
    </div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Code</th><th>Product</th><th>Note</th><?php if ($isCount): ?><th class="erp-num">Expected</th><th class="erp-num">Counted</th><th class="erp-num">Difference</th><?php else: ?><th class="erp-num">Quantity</th><?php endif; ?>
          <?php if ($showCost): ?><th class="erp-num">Cost per unit</th><?php endif; ?><?php if (!$draft): ?><th class="erp-num">Value</th><?php endif; ?></tr></thead>
        <tbody>
          <?php foreach ($lines as $line): $difference = $isCount && $line['quantity'] !== null ? Money::sub($line['quantity'], $line['expected']) : null; ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($line['product_code']); ?></td>
            <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/inventory/products/<?php echo htmlspecialchars($line['product_id']); ?>"><?php echo htmlspecialchars($line['product_name']); ?></a></td>
            <td class="cell-muted"><?php echo htmlspecialchars($line['note']); ?></td>
            <?php if ($isCount): ?><td class="erp-num"><?php echo $quantity($line['expected'], $line); ?></td><?php endif; ?>
            <td class="erp-num"><?php echo $isCount && $line['quantity'] === null ? '<span class="vtx-tag warning">Not counted</span>' : $quantity($line['quantity'], $line); ?></td>
            <?php if ($isCount): ?><td class="erp-num <?php echo $difference === null || Money::isZero($difference) ? '' : (Money::cmp($difference, '0') < 0 ? 'text-danger' : 'text-success'); ?>"><?php echo $quantity($difference, $line); ?></td><?php endif; ?>
            <?php if ($showCost): ?><td class="erp-num"><?php echo $line['unit_cost'] === null ? '-' : htmlspecialchars(Money::plain($line['unit_cost'])); ?></td><?php endif; ?>
            <?php if (!$draft): ?><td class="erp-num"><?php echo htmlspecialchars(Money::format($line['value'] ?? '0')); ?></td><?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!$draft): ?><tfoot><tr class="erp-total"><td colspan="<?php echo $columns + 1; ?>">Total</td><td class="erp-num"><?php echo htmlspecialchars(Money::format($total)); ?></td></tr></tfoot><?php endif; ?>
      </table>
    </div>
  </div>
</div>
