<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-building me-2 text-primary"></i><?php echo htmlspecialchars($company['legal_name'] ?: 'ERP'); ?></h1>
    <p class="vtx-page-desc">Company, currency, and what is waiting for you.</p>
  </div>
</div>

<?php if ($company['setup_at'] === null): ?>
<div class="vtx-panel">
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-building"></i></div>
    <div class="vtx-empty-title">Set up your company</div>
    <div class="vtx-empty-desc">Name the company and choose a preset. It fills in the currency, taxes, units, and the first fiscal year; you can change them afterwards.</div>
    <?php if (\App\CMS\Auth::can('erp.settings')): ?>
    <button type="button" class="btn btn-primary erp-hint" data-form-url="{{baseUrl}}/admin/erp/setup" data-form-title="Set up your company">
      <i class="pi pi-play me-1"></i> Start
    </button>
    <?php endif; ?>
  </div>
</div>
<?php else: ?>
<div class="vtx-stats">
  <div class="vtx-stat">
    <div class="vtx-stat-val"><?php echo htmlspecialchars($company['currency_code']); ?></div>
    <div class="vtx-stat-lbl">Base currency</div>
  </div>
  <div class="vtx-stat">
    <div class="vtx-stat-val"><?php echo htmlspecialchars($period['name'] ?? 'None'); ?></div>
    <div class="vtx-stat-lbl">Current period<?php echo $period ? ' (' . $period['status'] . ')' : ''; ?></div>
  </div>
  <div class="vtx-stat">
    <div class="vtx-stat-val"><?php echo count($approvals); ?></div>
    <div class="vtx-stat-lbl">Waiting for your approval</div>
  </div>
  <?php foreach ($cards as $card): ?>
  <div class="vtx-stat">
    <div class="vtx-stat-val"><a href="{{baseUrl}}<?php echo htmlspecialchars($card['url']); ?>"><?php echo htmlspecialchars($card['value']); ?></a></div>
    <div class="vtx-stat-lbl"><?php echo htmlspecialchars($card['label']); ?></div>
  </div>
  <?php endforeach; ?>
</div>

<?php if ($period === null): ?>
<div class="vtx-alert vtx-alert-warning mb-3">
  Today is in no accounting period, so nothing can be posted.
  <?php if (\App\CMS\Auth::can('erp.periods')): ?><a href="{{baseUrl}}/admin/erp/periods">Add the fiscal year</a>.<?php endif; ?>
</div>
<?php endif; ?>

<?php if ($approvals !== []): ?>
<div class="vtx-panel">
  <div class="vtx-panel-head">
    <h2 class="vtx-panel-title">Waiting for your approval</h2>
    <a href="{{baseUrl}}/admin/erp/approvals" class="btn btn-sm btn-outline-secondary">Open</a>
  </div>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <tbody>
        <?php foreach ($approvals as $approval): ?>
        <tr>
          <td class="cell-primary"><a href="{{baseUrl}}<?php echo htmlspecialchars($approval['url']); ?>"><?php echo htmlspecialchars($approval['title']); ?></a></td>
          <td class="cell-muted"><?php echo htmlspecialchars($approval['requested_by_name'] ?? '-'); ?></td>
          <td class="erp-num"><?php echo $approval['amount'] === null ? '' : htmlspecialchars(\App\Modules\ErpCore\Money::withSymbol($approval['amount'])); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>
