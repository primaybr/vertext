<?php

declare(strict_types=1);

namespace App\CMS;

use Core\Model;

/**
 * Runs recurring tasks and background jobs.
 *
 * Cron calls `php vertext schedule:run` once a minute. On a site without cron,
 * the same work is done in small portions after a response has been sent: when a
 * request queues a job, and at most once a minute while someone uses the admin.
 *
 * A module declares its tasks in module.json, handlers relative to its namespace:
 *
 *   "schedule": [ { "name": "publish-due", "handler": "PostEvents::publishDue", "every_minutes": 1 } ]
 */
final class Scheduler
{
    /** Row in scheduler_tasks that schedule:run refreshes on every call. */
    private const HEARTBEAT = 'cron';

    /** Row that spaces out the runs triggered by admin page views. */
    private const WEB = 'web';

    /** Without a heartbeat for this long, web requests take over. */
    private const CRON_LOST_SECONDS = 300;

    /** A task still marked running after this long belongs to a process that died. */
    private const STALE_SECONDS = 900;

    private const CRON_WORK_SECONDS = 50;
    private const WEB_WORK_SECONDS  = 5;

    private static bool $registered = false;
    private static bool $urgent     = false;

    /**
     * One cron tick: due tasks first, then jobs (including those the tasks queued).
     *
     * @return array{tasks: int, done: int, failed: int}
     */
    public static function run(int $seconds = self::CRON_WORK_SECONDS): array
    {
        self::finish(self::HEARTBEAT, 'ok', null, 0);

        return ['tasks' => self::runDueTasks()] + Jobs::work($seconds);
    }

    /** @return int Number of tasks that ran */
    public static function runDueTasks(): int
    {
        $ran = 0;
        foreach (self::tasks() as $task) {
            if (!self::claim($task['name'], $task['every_minutes'])) {
                continue;
            }

            $start = microtime(true);
            $error = null;
            try {
                $task['slug'] === null
                    ? ($task['handler'])()
                    : ModuleLoader::handler($task['slug'], $task['handler'])();
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
            self::finish($task['name'], $error === null ? 'ok' : 'failed', $error, (int) ((microtime(true) - $start) * 1000));
            $ran++;
        }

        return $ran;
    }

    /**
     * Every recurring task of the core and the enabled modules.
     *
     * @return list<array{name: string, slug: ?string, handler: mixed, every_minutes: int}>
     */
    public static function tasks(): array
    {
        $tasks = [['name' => 'core.prune-jobs', 'slug' => null, 'handler' => [Jobs::class, 'prune'], 'every_minutes' => 1440]];

        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            foreach ((array) ($manifest['schedule'] ?? []) as $task) {
                if (empty($task['name']) || empty($task['handler'])) {
                    continue;
                }
                $tasks[] = [
                    'name'          => "{$slug}.{$task['name']}",
                    'slug'          => $slug,
                    'handler'       => (string) $task['handler'],
                    'every_minutes' => max(1, (int) ($task['every_minutes'] ?? 60)),
                ];
            }
        }

        return $tasks;
    }

    /** UTC time of the last schedule:run, or null when it has never run. */
    public static function lastCronRun(): ?string
    {
        $row = (new Model('scheduler_tasks'))->where('name', self::HEARTBEAT)->get(1);

        return $row ? (string) $row['last_run_at'] : null;
    }

    public static function cronIsRunning(): bool
    {
        $last = self::lastCronRun();

        return $last !== null && $last >= Jobs::utc(-self::CRON_LOST_SECONDS);
    }

    /**
     * Do some of the work once this request's response is out, if cron is not
     * doing it. Jobs::push() passes $urgent so its job starts now, not at the
     * next once-a-minute slot.
     */
    public static function runAfterResponse(bool $urgent = false): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        self::$urgent = self::$urgent || $urgent;
        if (!self::$registered) {
            self::$registered = true;
            register_shutdown_function([self::class, 'afterResponse']);
        }
    }

    /** Shutdown callback of runAfterResponse(). */
    public static function afterResponse(): void
    {
        try {
            if (self::cronIsRunning() || (!self::claim(self::WEB, 1) && !self::$urgent)) {
                return;
            }

            // Free the visitor's session and, where PHP can, their connection
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            flush();
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            ignore_user_abort(true);
            set_time_limit(60);

            self::runDueTasks();
            Jobs::work(self::WEB_WORK_SECONDS);
        } catch (\Throwable $e) {
            error_log('Background work failed: ' . $e->getMessage());
        }
    }

    /** Mark a task as started if it is due; false when it is not, or another process has it. */
    private static function claim(string $name, int $everyMinutes): bool
    {
        // Cron starts a second or two earlier or later each minute; the half minute
        // of slack keeps a one-minute task from skipping every other tick
        $orm = new Model('scheduler_tasks');
        $orm->db->query(
            "INSERT INTO scheduler_tasks (name, last_run_at, last_status) VALUES (:name, :now, 'running')
             ON CONFLICT (name) DO UPDATE SET last_run_at = EXCLUDED.last_run_at, last_status = 'running'
             WHERE scheduler_tasks.last_run_at <= :due
               AND (scheduler_tasks.last_status <> 'running' OR scheduler_tasks.last_run_at <= :stale)
             RETURNING name"
        );
        $orm->db->arrayBind([
            ':name'  => $name,
            ':now'   => Jobs::utc(),
            ':due'   => Jobs::utc(30 - $everyMinutes * 60),
            ':stale' => Jobs::utc($name === self::WEB ? 0 : -self::STALE_SECONDS),
        ]);

        return $orm->db->single() !== false;
    }

    private static function finish(string $name, string $status, ?string $error, int $durationMs): void
    {
        $orm = new Model('scheduler_tasks');
        $orm->db->query(
            'INSERT INTO scheduler_tasks (name, last_run_at, last_status, last_error, duration_ms)
             VALUES (:name, :now, :status, :error, :ms)
             ON CONFLICT (name) DO UPDATE SET
                last_run_at = CASE WHEN EXCLUDED.name = :heartbeat THEN EXCLUDED.last_run_at ELSE scheduler_tasks.last_run_at END,
                last_status = EXCLUDED.last_status, last_error = EXCLUDED.last_error, duration_ms = EXCLUDED.duration_ms'
        );
        $orm->db->arrayBind([
            ':name'      => $name,
            ':now'       => Jobs::utc(),
            ':status'    => $status,
            ':error'     => $error === null ? null : mb_substr($error, 0, 1000),
            ':ms'        => $durationMs,
            ':heartbeat' => self::HEARTBEAT,
        ]);
        $orm->db->execute();
    }
}
