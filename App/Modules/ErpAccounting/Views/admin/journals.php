<?php $link = static fn(array $query): string => '?' . htmlspecialchars(http_build_query(array_filter($query, static fn($v): bool => $v !== '' && $v !== 1))); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-list me-2 text-primary"></i>Journals</h1>
    <p class="vtx-page-desc">Everything in the books. A draft counts once it is posted; a posted journal can only be reversed.</p>
  </div>
  <?php if ($hasAccounts && \App\CMS\Auth::can('erp.accounting.draft')): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/accounting/journals/form" data-form-title="New Journal" data-form-size="modal-xl"><i class="pi pi-plus me-1"></i> Add Journal</button>
  <?php endif; ?>
</div>

<?php if (!$hasAccounts): ?>
<div class="vtx-panel">
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-layers"></i></div>
    <div class="vtx-empty-title">Start with the accounts</div>
    <div class="vtx-empty-desc">The books need a chart of accounts first. You can load one and change it afterwards.</div>
    <a href="{{baseUrl}}/admin/erp/accounting/accounts" class="btn btn-primary erp-hint">Open Accounts</a>
  </div>
</div>
<?php else: ?>
<div class="vtx-panel mb-3">
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}/admin/erp/accounting" data-ajax-panel="erp-journals" class="d-flex gap-2">
      <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
      <input class="form-control form-control-sm" type="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Number, description, or reference" aria-label="Search journals">
      <button type="submit" class="btn btn-outline-secondary btn-sm">Search</button>
    </form>
  </div>
</div>

<div class="vtx-panel" id="erp-journals" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach (['' => 'All', 'draft' => 'Drafts', 'posted' => 'Posted'] as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/accounting<?php echo $link(['status' => $key]); ?>" class="vtx-filter-tab <?php echo $key === $status ? 'active' : ''; ?>"><?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span></a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($journals)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-list"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' ? 'No journals yet' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Date</th><th>Number</th><th>Description</th><th>Reference</th><th class="erp-num">Amount</th></tr></thead>
      <tbody>
        <?php foreach ($journals as $journal): ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($journal['entry_date'])); ?></td>
          <td class="cell-primary erp-nowrap"><a href="{{baseUrl}}/admin/erp/accounting/journals/<?php echo htmlspecialchars($journal['id']); ?>"><?php echo htmlspecialchars($journal['number'] ?? 'Draft'); ?></a>
            <?php if ($journal['reversal_of'] !== null): ?><span class="vtx-tag warning ms-2">Reversal</span><?php endif; ?></td>
          <td><?php echo htmlspecialchars($journal['description']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($journal['reference']); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(\App\Modules\ErpCore\Money::format($journal['total'])); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <div class="vtx-panel-foot d-flex align-items-center justify-content-between">
    <span>Page <?php echo $page; ?> of <?php echo $pages; ?>, <?php echo $total; ?> journals</span>
    <span>
      <?php if ($page > 1): ?><a href="{{baseUrl}}/admin/erp/accounting<?php echo $link(['status' => $status, 'search' => $search, 'page' => $page - 1]); ?>" class="btn btn-sm btn-outline-secondary">Previous</a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="{{baseUrl}}/admin/erp/accounting<?php echo $link(['status' => $status, 'search' => $search, 'page' => $page + 1]); ?>" class="btn btn-sm btn-outline-secondary">Next</a><?php endif; ?>
    </span>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php endif; ?>
