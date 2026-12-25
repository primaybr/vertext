<?php $canLeave = \App\CMS\Auth::can('erp.hr.leave'); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-calendar me-2 text-primary"></i>Leave</h1>
    <p class="vtx-page-desc">Who is away, and who asked to be. Requests are decided under <a href="{{baseUrl}}/admin/erp/approvals">Approvals</a>.</p>
  </div>
  <?php if ($canLeave): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/hr/leave/form" data-form-title="New Leave" data-form-size="modal-md"><i class="pi pi-plus me-1"></i> Add Leave</button>
  <?php endif; ?>
</div>

<?php $path = '/admin/erp/hr/leave'; $panel = 'erp-hr-leaves'; $placeholder = 'Employee or type'; $keep = ['filter' => $filter]; require dirname(__DIR__, 2) . '/erp-core/admin/_search.php'; ?>

<div class="vtx-panel" id="erp-hr-leaves" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach ($filters as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/hr/leave<?php echo $key === '' ? '' : "?filter={$key}"; ?>" class="vtx-filter-tab <?php echo (string) $key === $filter ? 'active' : ''; ?>"><?php echo $label; ?></a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($leaves)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-calendar"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' && $filter === '' ? 'No leave yet' : 'Nothing found'; ?></div>
  </div>
  <?php else: ?>
  <?php $showEmployee = true; $mayCancel = static fn(array $leave): bool => $canLeave; $cancelUrl = static fn(string $id): string => "{$baseUrl}/admin/erp/hr/leave/{$id}/cancel"; require __DIR__ . '/_leaves.php'; ?>
  <?php $noun = 'entries'; $query = ['filter' => $filter, 'search' => $search]; require dirname(__DIR__, 2) . '/erp-core/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
