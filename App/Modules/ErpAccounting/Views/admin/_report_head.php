<?php $query = http_build_query(array_filter(['account' => $account['id'] ?? null, 'from' => $report === 'balance-sheet' ? null : $from, 'to' => $to])); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-chart-bar me-2 text-primary"></i><?php echo $reports[$report]; ?></h1>
    <p class="vtx-page-desc"><?php echo htmlspecialchars($company['legal_name']); ?>, amounts in <?php echo htmlspecialchars($company['currency_code']); ?>. Only posted journals count.</p>
  </div>
  <a class="btn btn-outline-secondary" href="{{baseUrl}}/admin/erp/accounting/reports/<?php echo $report; ?>?<?php echo htmlspecialchars($query); ?>&amp;export=csv"><i class="pi pi-download me-1"></i> CSV</a>
</div>

<div class="vtx-panel mb-3">
  <div class="vtx-filter-tabs">
    <?php foreach ($reports as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/accounting/reports/<?php echo $key; ?>?<?php echo htmlspecialchars(http_build_query(['from' => $from, 'to' => $to])); ?>" class="vtx-filter-tab <?php echo $key === $report ? 'active' : ''; ?>"><?php echo $label; ?></a>
    <?php endforeach; ?>
  </div>
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}/admin/erp/accounting/reports/<?php echo $report; ?>" class="d-flex flex-wrap align-items-center gap-2">
      <?php if ($report === 'ledger'): ?>
      <div class="erp-line-wide">
        <select class="form-select" name="account" data-vtx-select data-searchable data-ajax-url="{{baseUrl}}/admin/erp/accounting/accounts/search" data-placeholder="Choose an account" aria-label="Account">
          <?php if ($account): ?><option value="<?php echo htmlspecialchars($account['id']); ?>" selected><?php echo htmlspecialchars("{$account['code']} {$account['name']}"); ?></option><?php endif; ?>
        </select>
      </div>
      <?php endif; ?>
      <?php if ($report !== 'balance-sheet'): ?>
      <label class="vtx-label mb-0" for="rp-from">From</label>
      <input class="form-control form-control-sm erp-date" type="date" id="rp-from" name="from" value="<?php echo htmlspecialchars($from); ?>">
      <?php endif; ?>
      <label class="vtx-label mb-0" for="rp-to"><?php echo $report === 'balance-sheet' ? 'As of' : 'to'; ?></label>
      <input class="form-control form-control-sm erp-date" type="date" id="rp-to" name="to" value="<?php echo htmlspecialchars($to); ?>">
      <button type="submit" class="btn btn-outline-secondary btn-sm">Show</button>
    </form>
  </div>
</div>
