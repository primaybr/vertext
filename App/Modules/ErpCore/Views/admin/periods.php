<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-calendar me-2 text-primary"></i>Accounting Periods</h1>
    <p class="vtx-page-desc">Documents can only be posted in an open period. Close a month once its books are done.</p>
  </div>
</div>

<div id="erp-periods" data-ajax-refreshable>
  <form id="erp-add-year" method="POST" action="{{baseUrl}}/admin/erp/periods/add-year" hidden>
    <input type="hidden" name="csrf_token" value="{{csrf_token}}">
    <input type="hidden" name="year" value="<?php echo (int) $nextYear; ?>">
  </form>
  <button type="button" class="btn btn-primary mb-3" data-confirm-form="erp-add-year"
          data-confirm-title="Add fiscal year" data-confirm-message="Add the twelve months of the fiscal year that starts in <?php echo (int) $nextYear; ?>?"
          data-confirm-label="Add" data-confirm-class="btn-primary" data-confirm-ajax="true" data-confirm-action="refresh">
    <i class="pi pi-plus me-1"></i> Add Fiscal Year <?php echo (int) $nextYear; ?>
  </button>

  <?php foreach ($years as $year => $periods): ?>
  <div class="vtx-panel mb-3">
    <div class="vtx-panel-head"><h2 class="vtx-panel-title">Fiscal year <?php echo (int) $year; ?></h2></div>
    <div class="vtx-table-wrap">
      <table class="vtx-table">
        <thead><tr><th>Period</th><th>From</th><th>To</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($periods as $period): $id = htmlspecialchars($period['id']); $open = $period['status'] === 'open'; ?>
          <tr>
            <td class="cell-primary"><?php echo htmlspecialchars($period['name']); ?></td>
            <td class="cell-muted"><?php echo date('M j, Y', (int) strtotime($period['starts_on'])); ?></td>
            <td class="cell-muted"><?php echo date('M j, Y', (int) strtotime($period['ends_on'])); ?></td>
            <td><span class="vtx-tag <?php echo $open ? 'success' : 'gray'; ?>"><?php echo $open ? 'Open' : 'Closed'; ?></span></td>
            <td>
              <?php if ($period['id'] === $closable || $period['id'] === $reopenable): ?>
              <div class="cell-actions">
                <form id="period-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/erp/periods/<?php echo $id; ?>/<?php echo $open ? 'close' : 'reopen'; ?>" hidden>
                  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
                </form>
                <button type="button" class="vtx-icon-btn" title="<?php echo $open ? 'Close' : 'Reopen'; ?>" data-confirm-form="period-<?php echo $id; ?>"
                        data-confirm-title="<?php echo $open ? 'Close' : 'Reopen'; ?> <?php echo htmlspecialchars($period['name']); ?>"
                        data-confirm-message="<?php echo $open ? 'Nothing can be posted in this period afterwards. You can reopen it.' : 'Documents can be posted in this period again.'; ?>"
                        data-confirm-label="<?php echo $open ? 'Close period' : 'Reopen'; ?>" data-confirm-class="btn-primary"
                        data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi <?php echo $open ? 'pi-lock' : 'pi-history'; ?>"></i></button>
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
