<?php

declare(strict_types=1);

namespace App\CMS;

use Core\Database\Connection;
use Core\Model;

/**
 * Background jobs, stored in the `jobs` table.
 *
 * A module declares its handlers in module.json, relative to its own namespace:
 *
 *   "jobs": { "deliver": "WebhookDispatcher::deliverJob" }
 *
 * and queues work as "{module slug}.{name}":
 *
 *   Jobs::push('webhooks.deliver', ['endpoint_id' => $id]);
 *
 * The handler receives the payload array. Returning means done; throwing means
 * the job is tried again later, up to max_attempts. A worker can die after the
 * work but before the job is marked done, so handlers must tolerate a second run.
 *
 * Jobs of a disabled module wait until it is enabled again.
 * Every timestamp in the table is UTC.
 */
final class Jobs
{
    /** Seconds to wait after the 1st, 2nd, ... failed attempt; the last value repeats. */
    private const BACKOFF = [60, 300, 1800, 7200, 43200];

    /** A job still running after this long belongs to a worker that died. */
    private const STALE_SECONDS = 900;

    private const KEEP_DONE_DAYS   = 7;
    private const KEEP_FAILED_DAYS = 30;

    /**
     * Queue a job. Pass the connection of an open transaction as $on to have the
     * job appear only if that transaction commits.
     *
     * @param string|null $uniqueKey Skip when a job with this key is already waiting or running
     * @return string|null Job id, or null when $uniqueKey made it a duplicate
     */
    public static function push(
        string $type,
        array $payload = [],
        int $delay = 0,
        int $maxAttempts = 5,
        ?string $uniqueKey = null,
        ?Connection $on = null
    ): ?string {
        $orm = $on === null ? new Model('jobs') : null;
        $row = self::row($on ?? $orm->db,
            'INSERT INTO jobs (type, payload, max_attempts, run_at, unique_key, created_at, updated_at)
             VALUES (:type, :payload, :max, :run_at, :ukey, :created, :updated)
             ON CONFLICT DO NOTHING RETURNING id',
            [
                ':type'    => $type,
                ':payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
                ':max'     => max(1, $maxAttempts),
                ':run_at'  => self::utc($delay),
                ':ukey'    => $uniqueKey,
                ':created' => self::utc(),
                ':updated' => self::utc(),
            ]
        );

        Scheduler::runAfterResponse(true);

        return $row === null ? null : (string) $row['id'];
    }

    /**
     * Run due jobs until none are left or $seconds have passed. A job that has
     * started is always finished, so the call can take longer than $seconds.
     *
     * @return array{done: int, failed: int}
     */
    public static function work(int $seconds): array
    {
        $result = ['done' => 0, 'failed' => 0];
        $until  = microtime(true) + $seconds;

        self::releaseStale();

        while (microtime(true) < $until && ($job = self::claim()) !== null) {
            $result[self::run($job) ? 'done' : 'failed']++;
        }

        return $result;
    }

    /** Put a failed job back in the queue with a fresh set of attempts. */
    public static function retry(string $id): bool
    {
        try {
            $changed = (new Model('jobs'))->withoutTimestamps()->where('id', $id)->where('status', 'failed')->update([
                'status' => 'pending', 'attempts' => 0, 'run_at' => self::utc(), 'finished_at' => null, 'updated_at' => self::utc(),
            ]);
        } catch (\Throwable $e) {
            // unique_key: the same work was queued again in the meantime
            if (str_contains(self::fullMessage($e), 'jobs_unique_key_open_uidx')) {
                return false;
            }
            throw $e;
        }

        return $changed > 0;
    }

    /** Delete old finished and failed jobs; scheduled daily by Scheduler. */
    public static function prune(): void
    {
        foreach (['done' => self::KEEP_DONE_DAYS, 'failed' => self::KEEP_FAILED_DAYS] as $status => $days) {
            (new Model('jobs'))->where('status', $status)
                ->whereRaw('finished_at < :cutoff', [':cutoff' => self::utc(-$days * 86400)])
                ->delete();
        }
    }

    /** Forget everything a module queued; called when it is uninstalled. */
    public static function forgetModule(string $slug): void
    {
        (new Model('jobs'))->whereRaw('starts_with(type, :prefix)', [':prefix' => $slug . '.'])->delete();
        (new Model('scheduler_tasks'))->whereRaw('starts_with(name, :prefix)', [':prefix' => $slug . '.'])->delete();
    }

    /** Current UTC time, shifted by $offset seconds, in the format the job tables store. */
    public static function utc(int $offset = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $offset);
    }

    /** Job types the enabled modules can handle: type => callable spec resolved by ModuleLoader. */
    private static function handlers(): array
    {
        $handlers = [];
        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            foreach ((array) ($manifest['jobs'] ?? []) as $name => $spec) {
                $handlers["{$slug}.{$name}"] = [$slug, (string) $spec];
            }
        }

        return $handlers;
    }

    /** Take the next due job. SKIP LOCKED lets several workers run side by side. */
    private static function claim(): ?array
    {
        $in    = [];
        $binds = [':now' => self::utc(), ':reserved' => self::utc(), ':updated' => self::utc()];
        foreach (array_keys(self::handlers()) as $i => $type) {
            $in[]             = ":type{$i}";
            $binds[":type{$i}"] = $type;
        }
        if ($in === []) {
            return null;
        }

        return self::row((new Model('jobs')),
            "UPDATE jobs SET status = 'running', attempts = attempts + 1, reserved_at = :reserved, updated_at = :updated
             WHERE id = (
                 SELECT id FROM jobs
                 WHERE status = 'pending' AND run_at <= :now AND type IN (" . implode(',', $in) . ')
                 ORDER BY run_at, created_at
                 LIMIT 1
                 FOR UPDATE SKIP LOCKED
             )
             RETURNING *',
            $binds
        );
    }

    private static function run(array $job): bool
    {
        $error = null;
        try {
            [$slug, $spec] = self::handlers()[$job['type']];
            ModuleLoader::handler($slug, $spec)((array) json_decode((string) $job['payload'], true));
        } catch (\Throwable $e) {
            $error = $e;
        }

        $attempts = (int) $job['attempts'];
        $final    = $error === null || $attempts >= (int) $job['max_attempts'];

        // "attempts" pins this run: if the job was declared stale and handed to
        // another worker meanwhile, that worker's result is the one that counts
        (new Model('jobs'))->withoutTimestamps()
            ->where('id', $job['id'])->where('status', 'running')->where('attempts', $attempts)
            ->update([
                'status'      => $error === null ? 'done' : ($final ? 'failed' : 'pending'),
                'run_at'      => $final ? $job['run_at'] : self::utc(self::BACKOFF[min($attempts, count(self::BACKOFF)) - 1]),
                'finished_at' => $final ? self::utc() : null,
                'last_error'  => $error === null ? null : mb_substr($error->getMessage(), 0, 1000),
                'updated_at'  => self::utc(),
            ]);

        return $error === null;
    }

    private static function releaseStale(): void
    {
        $orm = new Model('jobs');
        $orm->db->query(
            "UPDATE jobs SET
                status      = CASE WHEN attempts >= max_attempts THEN 'failed' ELSE 'pending' END,
                finished_at = CASE WHEN attempts >= max_attempts THEN CAST(:finished AS TIMESTAMP) END,
                last_error  = 'The worker stopped before finishing this job.',
                updated_at  = :updated
             WHERE status = 'running' AND reserved_at < :cutoff"
        );
        $orm->db->arrayBind([':finished' => self::utc(), ':updated' => self::utc(), ':cutoff' => self::utc(-self::STALE_SECONDS)]);
        $orm->db->execute();
    }

    /** Run one statement with RETURNING and give back its row. */
    private static function row(Model|Connection $on, string $sql, array $binds): ?array
    {
        // $on stays referenced for the whole call: a Model hands its connection back when destroyed
        $db = $on instanceof Model ? $on->db : $on;
        $db->query($sql);
        $db->arrayBind($binds);

        return $db->single() ?: null;
    }

    private static function fullMessage(\Throwable $e): string
    {
        $message = '';
        for (; $e !== null; $e = $e->getPrevious()) {
            $message .= $e->getMessage() . "\n";
        }

        return $message;
    }
}
