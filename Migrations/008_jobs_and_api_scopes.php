<?php

declare(strict_types=1);

/**
 * Background jobs, the scheduler's bookkeeping, and scopes on API keys.
 * All job and scheduler timestamps are UTC (see App\CMS\Jobs).
 */
class Migration_008_JobsAndApiScopes
{
    private \PDO $pdo;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function up(): void
    {
        foreach ([
            "CREATE TABLE IF NOT EXISTS jobs (
                id           UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
                type         VARCHAR(120) NOT NULL,
                payload      TEXT         NOT NULL DEFAULT '{}',
                status       VARCHAR(10)  NOT NULL DEFAULT 'pending'
                             CHECK (status IN ('pending', 'running', 'done', 'failed')),
                attempts     INT          NOT NULL DEFAULT 0,
                max_attempts INT          NOT NULL DEFAULT 5,
                run_at       TIMESTAMP    NOT NULL,
                reserved_at  TIMESTAMP,
                finished_at  TIMESTAMP,
                last_error   TEXT,
                unique_key   VARCHAR(190),
                created_at   TIMESTAMP    NOT NULL,
                updated_at   TIMESTAMP    NOT NULL
            )",
            'CREATE INDEX IF NOT EXISTS jobs_status_run_at_idx ON jobs (status, run_at)',
            "CREATE UNIQUE INDEX IF NOT EXISTS jobs_unique_key_open_uidx ON jobs (unique_key)
             WHERE unique_key IS NOT NULL AND status IN ('pending', 'running')",
            'CREATE TABLE IF NOT EXISTS scheduler_tasks (
                name        VARCHAR(120) PRIMARY KEY,
                last_run_at TIMESTAMP    NOT NULL,
                last_status VARCHAR(10)  NOT NULL,
                last_error  TEXT,
                duration_ms INT          NOT NULL DEFAULT 0
            )',
            // Until now created on the first API request only
            'CREATE TABLE IF NOT EXISTS api_keys (
                id           UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
                name         VARCHAR(150) NOT NULL,
                key_hash     VARCHAR(64)  UNIQUE NOT NULL,
                user_id      UUID,
                last_used_at TIMESTAMP,
                revoked_at   TIMESTAMP,
                created_at   TIMESTAMP    DEFAULT NOW(),
                updated_at   TIMESTAMP    DEFAULT NOW(),
                deleted_at   TIMESTAMP,
                created_by   UUID,
                updated_by   UUID,
                deleted_by   UUID
            )',
            "ALTER TABLE api_keys ADD COLUMN IF NOT EXISTS scopes TEXT NOT NULL DEFAULT '[]'",
            'CREATE TABLE IF NOT EXISTS api_rate_windows (
                id           UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
                bucket       VARCHAR(80) NOT NULL,
                window_start TIMESTAMP   NOT NULL,
                count        INT         NOT NULL DEFAULT 1,
                UNIQUE (bucket, window_start)
            )',
        ] as $sql) {
            $this->pdo->exec($sql);
        }
    }
}
