<?php

declare(strict_types=1);

/**
 * posts.slug and site_users.email were UNIQUE across soft-deleted rows too, so
 * a trashed post kept its slug reserved and a deleted member could never
 * register again. Scopes both to live rows. Modules installed after this
 * migration create the same indexes themselves.
 */
class Migration_005_SoftDeleteAwareUniqueIndexes
{
    private \PDO $pdo;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function up(): void
    {
        if ($this->tableExists('posts')) {
            $this->pdo->exec('ALTER TABLE posts DROP CONSTRAINT IF EXISTS posts_slug_key');
            $this->pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS posts_slug_active_uidx ON posts (slug) WHERE deleted_at IS NULL');
        }

        if ($this->tableExists('site_users')) {
            $this->pdo->exec('ALTER TABLE site_users DROP CONSTRAINT IF EXISTS site_users_email_key');
            $this->pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS site_users_email_active_uidx ON site_users (email) WHERE deleted_at IS NULL');
        }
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
