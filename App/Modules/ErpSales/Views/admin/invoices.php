<?php use App\Modules\ErpCore\Money; ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-file me-2 text-primary"></i>Invoices</h1>
    <p class="vtx-page-desc">What you charge customers. For goods, write the invoice from the order; services can be invoiced here.</p>
  </div>
  <?php if (\App\CMS\Auth::can('erp.sales.invoices')): ?>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/sales/invoices/new/credit" data-form-title="New Credit Note" data-form-size="modal-xl"><i class="pi pi-plus me-1"></i> Add Credit Note</button>
    <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/sales/invoices/new/invoice" data-form-title="New Invoice" data-form-size="modal-xl"><i class="pi pi-plus me-1"></i> Add Invoice</button>
  </div>
  <?php endif; ?>
</div>

<?php $path = '/admin/erp/sales/invoices'; $panel = 'erp-sales-invoices'; $placeholder = 'Number, customer, or order'; $keep = ['filter' => $filter]; require dirname(__DIR__, 2) . '/erp-core/admin/_search.php'; ?>

<div class="vtx-panel" id="erp-sales-invoices" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach (['' => 'All', 'draft' => 'Drafts', 'open' => 'Open', 'overdue' => 'Overdue'] as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/sales/invoices?<?php echo htmlspecialchars(http_build_query(array_filter(['filter' => $key, 'search' => $search]))); ?>" class="vtx-filter-tab <?php echo $key === $filter ? 'active' : ''; ?>"><?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span></a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($invoices)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-file"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' ? 'No invoices here' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Date</th><th>Number</th><th>Customer</th><th>Reference</th><th>Due</th><th class="erp-num">Total</th><th class="erp-num">Open</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($invoices as $invoice): $isCredit = $invoice['kind'] === 'credit'; $sign = $isCredit ? '-' : ''; $isOpen = !Money::isZero($invoice['open']); ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($invoice['invoice_date'])); ?></td>
          <td class="cell-primary erp-nowrap"><a href="{{baseUrl}}/admin/erp/sales/invoices/<?php echo htmlspecialchars($invoice['id']); ?>"><?php echo htmlspecialchars($invoice['number'] ?? 'Draft'); ?></a><?php if ($isCredit): ?> <span class="vtx-tag ms-2">Credit note</span><?php endif; ?></td>
          <td><?php echo htmlspecialchars($invoice['customer']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($invoice['reference']); ?></td>
          <td class="erp-nowrap <?php echo $isOpen && !$isCredit && $invoice['due_on'] < date('Y-m-d') ? 'text-danger' : 'cell-muted'; ?>"><?php echo $isCredit ? '' : date('M j, Y', (int) strtotime($invoice['due_on'])); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars($sign . Money::format($invoice['total'])); ?></td>
          <td class="erp-num"><?php echo $isOpen ? htmlspecialchars($sign . Money::format($invoice['open'])) : ''; ?></td>
          <td><?php if ($invoice['status'] === 'posted'): ?><span class="vtx-tag <?php echo $isOpen ? 'warning' : 'success'; ?>"><?php echo $isOpen ? 'Open' : 'Settled'; ?></span><?php else: ?><span class="vtx-tag"><?php echo ucfirst($invoice['status']); ?></span><?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'invoices'; $query = ['filter' => $filter, 'search' => $search]; require dirname(__DIR__, 2) . '/erp-core/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
