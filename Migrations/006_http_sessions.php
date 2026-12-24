<?php

declare(strict_types=1);

/**
 * Backing table for SESSION_DRIVER=database (Core\Http\PostgresSessionStore),
 * which shipped in 0.1.7 without a table to write to.
 */
class Migration_006_HttpSessions
{
    private \PDO $pdo;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function up(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS http_sessions (
            session_id VARCHAR(128) PRIMARY KEY,
            payload BYTEA NOT NULL,
            expires_at TIMESTAMPTZ NOT NULL,
            updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS http_sessions_expires_at_idx ON http_sessions (expires_at)');
    }
}
