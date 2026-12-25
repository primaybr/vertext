<?php use App\Modules\ErpCore\Money; $post = \App\CMS\Auth::can('erp.accounting.post') && $accounts !== []; ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-database me-2 text-primary"></i>Cash and Bank</h1>
    <p class="vtx-page-desc">Money received, paid, and moved between your own accounts.</p>
  </div>
  <?php if ($post): ?>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/accounting/cash/transfer" data-form-title="Transfer"><i class="pi pi-refresh me-1"></i> Transfer</button>
    <button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/accounting/cash/out" data-form-title="Money Out"><i class="pi pi-arrow-up me-1"></i> Money Out</button>
    <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/accounting/cash/in" data-form-title="Money In"><i class="pi pi-arrow-down me-1"></i> Money In</button>
  </div>
  <?php endif; ?>
</div>

<div id="erp-cash" data-ajax-refreshable>
  <div class="vtx-panel mb-3">
    <?php if ($accounts === []): ?>
    <div class="vtx-empty"><div class="vtx-empty-ico"><i class="pi pi-database"></i></div><div class="vtx-empty-title">No cash or bank accounts</div>
      <div class="vtx-empty-desc">Add them under <a href="{{baseUrl}}/admin/erp/accounting/accounts">Accounts</a>, in the category "Cash and bank".</div></div>
    <?php else: ?>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Account</th><th class="erp-num">Balance today</th></tr></thead>
        <tbody>
          <?php foreach ($accounts as $account): ?>
          <tr>
            <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/accounting/reports/ledger?account=<?php echo htmlspecialchars($account['id']); ?>"><?php echo htmlspecialchars("{$account['code']} {$account['name']}"); ?></a></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::withSymbol($balances[$account['id']] ?? '0')); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($recent !== []): ?>
  <div class="vtx-panel">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Latest entries</h2></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <tbody>
          <?php foreach ($recent as $journal): $kind = strtok($journal['kind'], '-'); ?>
          <tr>
            <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($journal['entry_date'])); ?></td>
            <td class="cell-primary erp-nowrap"><a href="{{baseUrl}}/admin/erp/accounting/journals/<?php echo htmlspecialchars($journal['id']); ?>"><?php echo htmlspecialchars($journal['number']); ?></a></td>
            <td><?php echo htmlspecialchars($journal['description']); ?></td>
            <td><?php if ($journal['reversal_of'] !== null): ?><span class="vtx-tag warning">Reversal</span><?php else: ?><span class="vtx-tag <?php echo ['in' => 'success', 'out' => 'gray', 'transfer' => 'info'][$kind]; ?>"><?php echo ucfirst($kind); ?></span><?php endif; ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format($journal['total'])); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>
