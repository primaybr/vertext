<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\CMS\Auth;
use App\CMS\Jobs;
use App\CMS\Scheduler;

/**
 * Background jobs and scheduled tasks (settings.manage).
 *
 * GET  /admin/jobs             -> index()   (?status=failed|pending|running|done)
 * POST /admin/jobs/{id}/retry  -> retry()
 * POST /admin/jobs/{id}/delete -> delete()
 */
class JobsController extends BaseController
{
    private const STATUSES = ['failed', 'pending', 'running', 'done'];
    private const PER_PAGE = 50;

    public function index(): void
    {
        $this->requirePermission('settings.manage');

        $status = (string) $this->input->get('status');
        $status = in_array($status, self::STATUSES, true) ? $status : 'failed';
        $page   = max(1, (int) $this->input->get('page'));

        $counts = array_column(
            $this->db('jobs')->select('status, COUNT(*) AS total')->groupBy('status')->get() ?: [],
            'total',
            'status'
        );
        $pages = max(1, (int) ceil((int) ($counts[$status] ?? 0) / self::PER_PAGE));
        $page  = min($page, $pages);

        $state = array_column($this->db('scheduler_tasks')->get() ?: [], null, 'name');
        $jobs  = $this->db('jobs')
            ->select('id, type, status, attempts, max_attempts, run_at, finished_at, last_error, created_at')
            ->where('status', $status)
            ->orderBy('updated_at', 'DESC')
            ->limitOffset(self::PER_PAGE, ($page - 1) * self::PER_PAGE)
            ->get() ?: [];

        $this->adminRender('admin/jobs/index', [
            'status'      => $status,
            'statuses'    => self::STATUSES,
            'counts'      => $counts,
            'page'        => $page,
            'pages'       => $pages,
            'jobs'        => array_map(static fn (array $job): array => [
                'created' => self::local($job['created_at']),
                'when'    => self::local($status === 'pending' ? $job['run_at'] : $job['finished_at']),
            ] + $job, $jobs),
            'tasks'       => array_map(static fn (array $task): array => [
                'name'          => $task['name'],
                'every_minutes' => $task['every_minutes'],
                'last_run'      => self::local($state[$task['name']]['last_run_at'] ?? null),
                'last_status'   => $state[$task['name']]['last_status'] ?? null,
                'last_error'    => $state[$task['name']]['last_error'] ?? null,
            ], Scheduler::tasks()),
            'cronRunning' => Scheduler::cronIsRunning(),
            'lastCronRun' => self::local(Scheduler::lastCronRun()),
        ], 'Background Jobs', 'jobs');
    }

    public function retry(string $id): void
    {
        $this->authorizeChange();

        if (!Jobs::retry($id)) {
            $this->json(['success' => false, 'message' => 'This job is no longer failed, or the same work is already queued.']);
        }

        Auth::audit('jobs.retry', 'jobs', $id);
        Scheduler::runAfterResponse(true);
        $this->json(['success' => true, 'message' => 'Job queued again.']);
    }

    public function delete(string $id): void
    {
        $this->authorizeChange();

        // A running job belongs to its worker
        if ($this->db('jobs')->where('id', $id)->where('status', 'running', '!=')->delete() < 1) {
            $this->json(['success' => false, 'message' => 'Job not found, or it is running right now.']);
        }

        Auth::audit('jobs.delete', 'jobs', $id);
        $this->json(['success' => true, 'message' => 'Job deleted.']);
    }

    /** The job tables store UTC; show it in the site's timezone. */
    private static function local(?string $utc): string
    {
        return $utc === null ? '-' : date('M j, H:i', (int) strtotime($utc . ' UTC'));
    }

    private function authorizeChange(): void
    {
        $this->requirePermission('settings.manage');

        if (!$this->csrf->validateToken($this->input->post('csrf_token') ?? '')) {
            $this->json(['success' => false, 'message' => 'Security token invalid.'], 403);
        }
    }
}
