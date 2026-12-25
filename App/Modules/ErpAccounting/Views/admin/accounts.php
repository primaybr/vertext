<?php use App\Modules\ErpAccounting\Accounts; use App\Modules\ErpCore\Money; $manage = \App\CMS\Auth::can('erp.accounting.accounts'); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-layers me-2 text-primary"></i>Accounts</h1>
    <p class="vtx-page-desc">The chart of accounts, with balances as of today.</p>
  </div>
  <?php if ($manage): ?>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/accounting/accounts/defaults" data-form-title="Default Accounts"><i class="pi pi-sliders me-1"></i> Default Accounts</button>
    <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/accounting/accounts/form" data-form-title="New Account" data-form-size="modal-md"><i class="pi pi-plus me-1"></i> Add Account</button>
  </div>
  <?php endif; ?>
</div>

<div id="erp-accounts" data-ajax-refreshable>
  <?php if ($groups === []): ?>
  <div class="vtx-panel">
    <div class="vtx-empty">
      <div class="vtx-empty-ico"><i class="pi pi-layers"></i></div>
      <div class="vtx-empty-title">No accounts yet</div>
      <div class="vtx-empty-desc">Load a ready-made chart and change what you need, or add accounts one by one.</div>
      <?php if ($manage): ?><button type="button" class="btn btn-primary erp-hint" data-form-url="{{baseUrl}}/admin/erp/accounting/accounts/chart" data-form-title="Load Chart of Accounts" data-form-size="modal-md">Load a Chart</button><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
  <?php foreach ($groups as $category => $accounts): ?>
  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title"><?php echo Accounts::CATEGORIES[$category][0]; ?></h2></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <tbody>
          <?php foreach ($accounts as $account): $id = htmlspecialchars($account['id']); $balance = $balances[$account['id']] ?? '0'; ?>
          <tr>
            <td class="cell-muted erp-nowrap erp-code"><?php echo htmlspecialchars($account['code']); ?></td>
            <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/accounting/reports/ledger?account=<?php echo $id; ?>"><?php echo htmlspecialchars($account['name']); ?></a>
              <?php if (!$account['is_active']): ?><span class="vtx-tag gray ms-2">Inactive</span><?php endif; ?>
              <?php if (isset($roles[$account['id']]) || $account['description'] !== ''): ?><div class="cell-muted"><?php echo htmlspecialchars(implode('. ', array_filter([$account['description'], isset($roles[$account['id']]) ? 'Default for: ' . implode(', ', $roles[$account['id']]) : '']))); ?></div><?php endif; ?></td>
            <td class="erp-num"><?php echo htmlspecialchars(Money::format(Accounts::isDebit($category) ? $balance : Money::sub('0', $balance))); ?></td>
            <td class="erp-actions">
              <?php if ($manage): ?>
              <div class="cell-actions">
                <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/erp/accounting/accounts/<?php echo $id; ?>/form" data-form-title="Edit Account" data-form-size="modal-md"><i class="pi pi-edit"></i></button>
                <form id="del-account-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/erp/accounting/accounts/<?php echo $id; ?>/delete" hidden>
                  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
                </form>
                <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-account-<?php echo $id; ?>" data-confirm-title="Delete account"
                        data-confirm-message="Delete &quot;<?php echo htmlspecialchars($account['name']); ?>&quot;? Only accounts without entries can be deleted." data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
              </div>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endforeach; ?>
</div>
