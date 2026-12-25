<?php use App\Modules\ErpCore\Money; ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-clipboard me-2 text-primary"></i>Supplier Bills</h1>
    <p class="vtx-page-desc">What suppliers charge. For goods, enter the bill from the purchase order; services and other costs can be entered here.</p>
  </div>
  <?php if (\App\CMS\Auth::can('erp.purchasing.bills')): ?>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/purchasing/bills/new/credit" data-form-title="New Credit Note" data-form-size="modal-xl"><i class="pi pi-plus me-1"></i> Add Credit Note</button>
    <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/purchasing/bills/new/bill" data-form-title="New Bill" data-form-size="modal-xl"><i class="pi pi-plus me-1"></i> Add Bill</button>
  </div>
  <?php endif; ?>
</div>

<?php $path = '/admin/erp/purchasing/bills'; $panel = 'erp-purchase-bills'; $placeholder = 'Number, supplier, or order'; $keep = ['filter' => $filter]; require dirname(__DIR__, 2) . '/erp-core/admin/_search.php'; ?>

<div class="vtx-panel" id="erp-purchase-bills" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach (['' => 'All', 'draft' => 'Drafts', 'open' => 'Open', 'overdue' => 'Overdue'] as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/purchasing/bills?<?php echo htmlspecialchars(http_build_query(array_filter(['filter' => $key, 'search' => $search]))); ?>" class="vtx-filter-tab <?php echo $key === $filter ? 'active' : ''; ?>"><?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span></a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($bills)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-clipboard"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' ? 'No bills here' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Date</th><th>Number</th><th>Supplier</th><th>Supplier's number</th><th>Due</th><th class="erp-num">Total</th><th class="erp-num">Open</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($bills as $bill): $isCredit = $bill['kind'] === 'credit'; $sign = $isCredit ? '-' : ''; $isOpen = !Money::isZero($bill['open']); ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($bill['bill_date'])); ?></td>
          <td class="cell-primary erp-nowrap"><a href="{{baseUrl}}/admin/erp/purchasing/bills/<?php echo htmlspecialchars($bill['id']); ?>"><?php echo htmlspecialchars($bill['number'] ?? 'Draft'); ?></a><?php if ($isCredit): ?> <span class="vtx-tag ms-2">Credit note</span><?php endif; ?></td>
          <td><?php echo htmlspecialchars($bill['supplier']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($bill['reference']); ?></td>
          <td class="erp-nowrap <?php echo $isOpen && !$isCredit && $bill['due_on'] < date('Y-m-d') ? 'text-danger' : 'cell-muted'; ?>"><?php echo $isCredit ? '' : date('M j, Y', (int) strtotime($bill['due_on'])); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars($sign . Money::format($bill['total'])); ?></td>
          <td class="erp-num"><?php echo $isOpen ? htmlspecialchars($sign . Money::format($bill['open'])) : ''; ?></td>
          <td><?php if ($bill['status'] === 'posted'): ?><span class="vtx-tag <?php echo $isOpen ? 'warning' : 'success'; ?>"><?php echo $isOpen ? 'Open' : 'Settled'; ?></span><?php else: ?><span class="vtx-tag"><?php echo ucfirst($bill['status']); ?></span><?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'bills'; $query = ['filter' => $filter, 'search' => $search]; require dirname(__DIR__, 2) . '/erp-core/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
