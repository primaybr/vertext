<?php $canManage = \App\CMS\Auth::can('erp.hr.manage'); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-users me-2 text-primary"></i>Employees</h1>
    <p class="vtx-page-desc">Everybody who works here, with contracts and leave.</p>
  </div>
  <?php if ($canManage): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/erp/hr/form" data-form-title="New Employee" data-form-size="modal-lg"><i class="pi pi-plus me-1"></i> Add Employee</button>
  <?php endif; ?>
</div>

<?php $path = '/admin/erp/hr'; $panel = 'erp-hr-employees'; $placeholder = 'Name, number, job title, department, email, or phone'; $keep = ['filter' => $filter, 'department' => $department]; require dirname(__DIR__, 2) . '/erp-core/admin/_search.php'; ?>

<div class="vtx-panel" id="erp-hr-employees" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach ($filters as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/hr<?php echo $key === '' ? '' : "?filter={$key}"; ?>" class="vtx-filter-tab <?php echo (string) $key === $filter ? 'active' : ''; ?>"><?php echo $label; ?></a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($employees)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-users"></i></div>
    <div class="vtx-empty-title"><?php echo $search === '' && $filter === '' && $department === '' ? 'No employees yet' : 'Nobody found'; ?></div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Number</th><th>Name</th><th>Department</th><th>Email</th><th>Phone</th><th><?php echo $filter === 'left' ? 'Last day' : 'First day'; ?></th></tr></thead>
      <tbody>
        <?php foreach ($employees as $row): ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($row['number']); ?></td>
          <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/hr/employees/<?php echo htmlspecialchars($row['id']); ?>"><?php echo htmlspecialchars($row['name']); ?></a>
            <?php if ($row['job_title'] !== ''): ?><div class="cell-muted"><?php echo htmlspecialchars($row['job_title']); ?></div><?php endif; ?></td>
          <td><?php echo htmlspecialchars($row['department'] ?? ''); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($row['email']); ?></td>
          <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($row['phone']); ?></td>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($filter === 'left' ? $row['left_on'] : $row['joined_on'])); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $noun = 'employees'; $query = ['filter' => $filter, 'search' => $search, 'department' => $department]; require dirname(__DIR__, 2) . '/erp-core/admin/_pager.php'; ?>
  <?php endif; ?>
</div>
