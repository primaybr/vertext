<?php $manage = \App\CMS\Auth::can('erp.contacts.manage'); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-clock me-2 text-primary"></i>Activities</h1>
    <p class="vtx-page-desc">Calls, meetings, and tasks that still have to be done. Add one on the page of a contact.</p>
  </div>
</div>

<div class="vtx-panel" id="erp-activities" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach (['mine' => 'Yours', 'all' => 'Everybody'] as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/contacts/activities?who=<?php echo $key; ?>" class="vtx-filter-tab <?php echo $key === $who ? 'active' : ''; ?>"><?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span></a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($activities)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-check-circle"></i></div>
    <div class="vtx-empty-title">Nothing to do</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Due</th><th>Activity</th><th>Contact</th><th>Assigned to</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($activities as $activity): $url = $baseUrl . '/admin/erp/contacts/' . $activity['contact_id']; ?>
        <tr>
          <td class="erp-nowrap"><span class="vtx-tag <?php echo $activity['due_on'] < $today ? 'error' : ($activity['due_on'] === $today ? 'warning' : 'info'); ?>"><?php echo date('M j, Y', (int) strtotime($activity['due_on'])); ?></span></td>
          <td><span class="cell-primary"><?php echo htmlspecialchars($activity['subject']); ?></span><div class="cell-muted"><?php echo \App\Modules\ErpContacts\Activities::TYPES[$activity['type']]; ?></div></td>
          <td><a href="<?php echo htmlspecialchars($url); ?>"><?php echo htmlspecialchars($activity['contact_name']); ?></a></td>
          <td class="cell-muted"><?php echo htmlspecialchars($activity['assigned_name'] ?? '-'); ?></td>
          <td>
            <?php if ($manage): ?>
            <div class="cell-actions">
              <form method="POST" action="<?php echo htmlspecialchars($url . '/activities/' . $activity['id']); ?>/done" data-ajax-form data-ajax-panel="erp-activities">
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
                <button type="submit" class="btn btn-sm btn-outline-secondary">Done</button>
              </form>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <div class="vtx-panel-foot d-flex align-items-center justify-content-between">
    <span>Page <?php echo $page; ?> of <?php echo $pages; ?></span>
    <span>
      <?php if ($page > 1): ?><a href="{{baseUrl}}/admin/erp/contacts/activities?who=<?php echo $who; ?>&amp;page=<?php echo $page - 1; ?>" class="btn btn-sm btn-outline-secondary">Previous</a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="{{baseUrl}}/admin/erp/contacts/activities?who=<?php echo $who; ?>&amp;page=<?php echo $page + 1; ?>" class="btn btn-sm btn-outline-secondary">Next</a><?php endif; ?>
    </span>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
