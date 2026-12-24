<?php

declare(strict_types=1);

/**
 * Schema gaps between fresh and upgraded installs, plus the audit.view
 * permission. Modules installed after this migration create the same columns
 * themselves, so every step only touches tables that already exist.
 */
class Migration_007_Patch018a
{
    private const COLUMNS = [
        // Written by Core\Model on every update/save, but missing on fresh installs
        'contact_submissions' => ['updated_at TIMESTAMP DEFAULT NOW()'],
        'webhook_logs'        => ['updated_at TIMESTAMP DEFAULT NOW()'],
        // Until now only added on the first public page view
        'posts'               => ['published_at TIMESTAMP', 'expire_at TIMESTAMP'],
        'pages'               => ['published_at TIMESTAMP', 'expire_at TIMESTAMP'],
    ];

    private \PDO $pdo;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (!$this->tableExists($table)) {
                continue;
            }
            foreach ($columns as $column) {
                $this->pdo->exec("ALTER TABLE {$table} ADD COLUMN IF NOT EXISTS {$column}");
            }
        }

        $this->pdo->exec(
            "INSERT INTO permissions (name, slug, description, module)
             VALUES ('audit.view', 'audit.view', 'View the audit log', 'settings')
             ON CONFLICT DO NOTHING"
        );
        $this->pdo->exec(
            "INSERT INTO role_permissions (role_id, permission_id)
             SELECT r.id, p.id FROM roles r, permissions p
             WHERE r.slug = 'administrator' AND p.slug = 'audit.view'
             ON CONFLICT DO NOTHING"
        );
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = :table"
        );
        $stmt->execute([':table' => $table]);
        return (bool) $stmt->fetchColumn();
    }
}
