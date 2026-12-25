<?php

declare(strict_types=1);

/**
 * Publish permissions are enforced from 0.1.9 on. Until now every role that could
 * create or edit content could also publish it, so those roles receive the
 * permission here; take it away per role to require a review.
 *
 * Also scopes the slugs of pages, events, forms, albums, videos and post series
 * to rows that are not in the trash, as 005 did for posts. Modules installed
 * after this migration create the same indexes themselves.
 */
class Migration_009_PublishRightsAndSlugs
{
    private \PDO $pdo;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function up(): void
    {
        foreach (['posts', 'pages', 'gallery', 'videos'] as $group) {
            $this->pdo->exec(
                "INSERT INTO role_permissions (role_id, permission_id)
                 SELECT DISTINCT held.role_id, publish.id
                 FROM role_permissions held
                 JOIN permissions p ON p.id = held.permission_id AND p.slug IN ('{$group}.create', '{$group}.edit')
                 JOIN permissions publish ON publish.slug = '{$group}.publish'
                 ON CONFLICT DO NOTHING"
            );
        }

        foreach (['events', 'form_definitions', 'galleries', 'videos', 'post_series'] as $table) {
            if ($this->tableExists($table)) {
                $this->pdo->exec("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_slug_key");
                $this->pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS {$table}_slug_active_uidx ON {$table} (slug) WHERE deleted_at IS NULL");
            }
        }

        if ($this->tableExists('pages')) {
            $this->pdo->exec('ALTER TABLE pages DROP CONSTRAINT IF EXISTS pages_slug_key');
            $this->pdo->exec('DROP INDEX IF EXISTS pages_slug_lang_uidx');
            $this->pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS pages_slug_lang_active_uidx ON pages (slug, lang) WHERE deleted_at IS NULL');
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
