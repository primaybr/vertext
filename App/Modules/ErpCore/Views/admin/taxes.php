<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-tag me-2 text-primary"></i>Taxes</h1>
    <p class="vtx-page-desc">Each tax has rates with a start date. Documents use the rate of their own date, and keep it.</p>
  </div>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/taxes/form" data-form-title="New Tax">
    <i class="pi pi-plus me-1"></i> Add Tax
  </button>
</div>

<div class="vtx-panel" id="erp-taxes" data-ajax-refreshable>
  <?php if (empty($taxes)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-tag"></i></div>
    <div class="vtx-empty-title">No taxes yet</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Code</th><th>Tax</th><th>Rate</th><th>From</th><th>Source</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($taxes as $tax): $taxId = htmlspecialchars($tax['id']); $current = false; ?>
        <tr>
          <td><code><?php echo htmlspecialchars($tax['code']); ?></code></td>
          <td colspan="4"><span class="cell-primary"><?php echo htmlspecialchars($tax['name']); ?></span>
            <?php if ($tax['description'] !== ''): ?><div class="cell-muted"><?php echo htmlspecialchars($tax['description']); ?></div><?php endif; ?></td>
          <td>
            <div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Add rate" data-form-url="{{baseUrl}}/admin/erp/taxes/<?php echo $taxId; ?>/rate" data-form-title="New Rate"><i class="pi pi-plus"></i></button>
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/erp/taxes/<?php echo $taxId; ?>/form" data-form-title="Edit Tax"><i class="pi pi-edit"></i></button>
              <form id="del-tax-<?php echo $taxId; ?>" method="POST" action="{{baseUrl}}/admin/erp/taxes/<?php echo $taxId; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-tax-<?php echo $taxId; ?>"
                      data-confirm-title="Delete tax" data-confirm-message="Move &quot;<?php echo htmlspecialchars($tax['name']); ?>&quot; to the trash? Existing documents keep it."
                      data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
            </div>
          </td>
        </tr>
        <?php foreach ($rates[$tax['id']] ?? [] as $rate): $rateId = htmlspecialchars($rate['id']);
              $state = $rate['valid_from'] > $today ? 'Upcoming' : ($current ? 'Past' : 'Current'); $current = $current || $state === 'Current'; ?>
        <tr>
          <td></td>
          <td><span class="vtx-tag <?php echo ['Current' => 'success', 'Upcoming' => 'info', 'Past' => 'gray'][$state]; ?>"><?php echo $state; ?></span></td>
          <td class="erp-nowrap"><?php echo htmlspecialchars($rate['label']); ?></td>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($rate['valid_from'])); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($rate['source']); ?></td>
          <td>
            <div class="cell-actions">
              <form id="del-rate-<?php echo $rateId; ?>" method="POST" action="{{baseUrl}}/admin/erp/taxes/rates/<?php echo $rateId; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete rate" data-confirm-form="del-rate-<?php echo $rateId; ?>"
                      data-confirm-title="Delete rate" data-confirm-message="Delete the rate <?php echo htmlspecialchars($rate['label']); ?>? Existing documents keep it."
                      data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
