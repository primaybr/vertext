<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-check-circle me-2 text-primary"></i>Approvals</h1>
    <p class="vtx-page-desc">Documents waiting for your decision.</p>
  </div>
</div>

<div class="vtx-panel mb-3" id="erp-approvals" data-ajax-refreshable>
  <?php if (empty($approvals)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-check-circle"></i></div>
    <div class="vtx-empty-title">Nothing is waiting for you</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Document</th><th>Type</th><th>Asked by</th><th>Since</th><th class="erp-num">Amount</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($approvals as $approval): ?>
        <tr>
          <td class="cell-primary"><a href="{{baseUrl}}<?php echo htmlspecialchars($approval['url']); ?>"><?php echo htmlspecialchars($approval['title']); ?></a></td>
          <td class="cell-muted"><?php echo htmlspecialchars($types[$approval['type']]['label'] ?? $approval['type']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($approval['requested_by_name'] ?? '-'); ?></td>
          <td class="cell-muted"><?php echo date('M j, Y H:i', (int) strtotime($approval['created_at'])); ?></td>
          <td class="erp-num"><?php echo $approval['amount'] === null ? '-' : htmlspecialchars(\App\Modules\ErpCore\Money::withSymbol($approval['amount'])); ?></td>
          <td>
            <div class="cell-actions">
              <button type="button" class="btn btn-sm btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/approvals/<?php echo htmlspecialchars($approval['id']); ?>/form" data-form-title="Approve or reject" data-form-size="modal-md">Decide</button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<?php if (\App\CMS\Auth::can('erp.settings') && !empty($types)): ?>
<div class="vtx-panel" id="erp-approval-rules" data-ajax-refreshable>
  <div class="vtx-panel-head"><h2 class="vtx-panel-title">Rules</h2></div>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Document</th><th>Approval</th><th>Own documents</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($types as $type => $declared): $minimum = $rules[$type]['min_amount'] ?? (empty($declared['always']) ? null : '0'); ?>
        <tr>
          <td class="cell-primary"><?php echo htmlspecialchars($declared['label']); ?></td>
          <td><?php echo $minimum === null ? 'Not needed' : (\App\Modules\ErpCore\Money::isZero($minimum) ? 'Always' : 'From ' . htmlspecialchars(\App\Modules\ErpCore\Money::withSymbol($minimum))); ?></td>
          <td class="cell-muted"><?php echo $minimum === null ? '-' : (empty($rules[$type]['allow_self']) ? 'Someone else approves' : 'May approve their own'); ?></td>
          <td>
            <div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/erp/approvals/rules/<?php echo htmlspecialchars($type); ?>" data-form-title="Approval rule" data-form-size="modal-md"><i class="pi pi-edit"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
