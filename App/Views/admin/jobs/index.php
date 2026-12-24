<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-refresh me-2 text-primary"></i>Background Jobs</h1>
    <p class="vtx-page-desc">Work done outside page loads: webhook deliveries, scheduled publishing, and other recurring tasks.</p>
  </div>
</div>

<div class="vtx-panel mb-3">
  <div class="vtx-panel-head">
    <h2 class="vtx-panel-title">Cron</h2>
    <span class="vtx-tag <?php echo $cronRunning ? 'success' : 'warning'; ?>"><?php echo $cronRunning ? 'Running' : 'Not running'; ?></span>
  </div>
  <div class="vtx-panel-body">
    <?php if ($cronRunning): ?>
    <p class="mb-0">Last run <?php echo htmlspecialchars($lastCronRun); ?>.</p>
    <?php else: ?>
    <p><?php echo $lastCronRun === '-' ? 'Cron has not run yet.' : 'Last run ' . htmlspecialchars($lastCronRun) . '.'; ?>
      Until it does, jobs run in small portions while someone uses the admin, so they can be late. Add this line to the server's crontab:</p>
    <code>* * * * * cd /path/to/vertext &amp;&amp; php vertext schedule:run</code>
    <?php endif; ?>
  </div>
</div>

<div class="vtx-panel mb-3" id="jobs-tasks" data-ajax-refreshable>
  <div class="vtx-panel-head"><h2 class="vtx-panel-title">Scheduled tasks</h2></div>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Task</th><th>Every</th><th>Last run</th><th>Result</th></tr></thead>
      <tbody>
        <?php foreach ($tasks as $task): $every = $task['every_minutes']; ?>
        <tr>
          <td><span class="cell-primary"><?php echo htmlspecialchars($task['name']); ?></span></td>
          <td class="cell-muted"><?php echo $every % 1440 === 0 ? ($every / 1440) . ' day(s)' : ($every % 60 === 0 ? ($every / 60) . ' hour(s)' : $every . ' min'); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($task['last_run']); ?></td>
          <td>
            <?php if ($task['last_status'] === null): ?>
            <span class="vtx-tag gray">Not yet</span>
            <?php else: ?>
            <span class="vtx-tag <?php echo ['ok' => 'success', 'failed' => 'error'][$task['last_status']] ?? 'info'; ?>"><?php echo htmlspecialchars($task['last_status']); ?></span>
            <?php if (!empty($task['last_error'])): ?><div class="cell-muted"><?php echo htmlspecialchars($task['last_error']); ?></div><?php endif; ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="vtx-panel" id="jobs-list" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach ($statuses as $tab): ?>
    <a href="{{baseUrl}}/admin/jobs?status=<?php echo $tab; ?>" class="vtx-filter-tab <?php echo $tab === $status ? 'active' : ''; ?>">
      <?php echo ucfirst($tab); ?> <span class="count"><?php echo (int) ($counts[$tab] ?? 0); ?></span>
    </a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($jobs)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-check-circle"></i></div>
    <div class="vtx-empty-title">No <?php echo $status; ?> jobs</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Job</th><th>Created</th><th><?php echo $status === 'pending' ? 'Next try' : 'Finished'; ?></th><th>Tries</th><th>Last error</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($jobs as $job): $id = htmlspecialchars($job['id']); ?>
        <tr>
          <td><span class="cell-primary"><?php echo htmlspecialchars($job['type']); ?></span></td>
          <td class="cell-muted"><?php echo htmlspecialchars($job['created']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($job['when']); ?></td>
          <td class="cell-muted"><?php echo (int) $job['attempts']; ?> / <?php echo (int) $job['max_attempts']; ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars((string) $job['last_error']); ?></td>
          <td>
            <div class="cell-actions">
              <?php if ($status === 'failed'): ?>
              <form id="retry-job-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/jobs/<?php echo $id; ?>/retry" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn" title="Try again"
                      data-confirm-form="retry-job-<?php echo $id; ?>"
                      data-confirm-title="Try again"
                      data-confirm-message="Run this job again?"
                      data-confirm-label="Try again"
                      data-confirm-class="btn-primary"
                      data-confirm-ajax="true" data-confirm-action="refresh">
                <i class="pi pi-refresh"></i>
              </button>
              <?php endif; ?>
              <?php if ($status !== 'running'): ?>
              <form id="delete-job-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/jobs/<?php echo $id; ?>/delete" hidden>
                <input type="hidden" name="csrf_token" value="{{csrf_token}}">
              </form>
              <button type="button" class="vtx-icon-btn danger" title="Delete"
                      data-confirm-form="delete-job-<?php echo $id; ?>"
                      data-confirm-title="Delete job"
                      data-confirm-message="<?php echo $status === 'pending' ? 'This work will not be done.' : 'Remove this job from the list?'; ?>"
                      data-confirm-label="Delete"
                      data-confirm-ajax="true" data-confirm-action="refresh">
                <i class="pi pi-trash"></i>
              </button>
              <?php endif; ?>
            </div>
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
      <?php if ($page > 1): ?><a href="{{baseUrl}}/admin/jobs?status=<?php echo $status; ?>&amp;page=<?php echo $page - 1; ?>" class="btn btn-sm btn-outline-secondary">Newer</a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="{{baseUrl}}/admin/jobs?status=<?php echo $status; ?>&amp;page=<?php echo $page + 1; ?>" class="btn btn-sm btn-outline-secondary">Older</a><?php endif; ?>
    </span>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
