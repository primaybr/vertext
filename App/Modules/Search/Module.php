<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\CMS\ModuleInterface;

class Module implements ModuleInterface
{
    public function install(\Core\Database\Connection $db): void
    {
        // Full-text search index table (stores pre-indexed searchable content)
        $db->query("CREATE TABLE IF NOT EXISTS search_index (
            id           UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
            content_type VARCHAR(20)  NOT NULL,
            content_id   UUID         NOT NULL,
            title        VARCHAR(255) NOT NULL,
            body         TEXT,
            url          VARCHAR(500) NOT NULL,
            indexed_at   TIMESTAMP    DEFAULT NOW(),
            UNIQUE (content_type, content_id)
        )");
        $db->execute();

        $db->query("CREATE INDEX IF NOT EXISTS idx_search_index_type ON search_index (content_type)");
        $db->execute();

        $permSql = "INSERT INTO permissions (name, slug, description, module)
                    VALUES (:name, :slug, :desc, 'search')
                    ON CONFLICT (slug) DO NOTHING";
        foreach ([
            ['Manage Search', 'search.manage', 'Access search admin and reindex'],
        ] as [$name, $slug, $desc]) {
            $db->query($permSql);
            $db->arrayBind([':name' => $name, ':slug' => $slug, ':desc' => $desc]);
            $db->execute();
        }

        $db->query(
            "INSERT INTO role_permissions (role_id, permission_id)
             SELECT r.id, p.id
             FROM   roles r, permissions p
             WHERE  r.slug = 'administrator' AND p.module = 'search'
             ON CONFLICT DO NOTHING"
        );
        $db->execute();

        // Auto-insert into primary navigation if Navigation module is installed
        try {
            $db->query("SAVEPOINT sp_search_nav"); $db->execute();
            $pm = \Core\Model::on($db, 'nav_menus')->select('id')->where('slug', 'primary')->get(1);
            if ($pm) {
                $exists = \Core\Model::on($db, 'nav_items')
                    ->where('menu_id', $pm['id'])->where('url', '/search')->get(1);
                if (!$exists) {
                    $order = (int) (\Core\Model::on($db, 'nav_items')
                        ->where('menu_id', $pm['id'])->whereRaw('parent_id IS NULL', [])->totalRows() ?: 0);
                    \Core\Model::on($db, 'nav_items')->save([
                        'menu_id'     => $pm['id'],
                        'type'        => 'module',
                        'label'       => 'Search',
                        'url'         => '/search',
                        'sort_order'  => $order,
                        'open_in_new' => false,
                    ]);
                }
            }
            $db->query("RELEASE SAVEPOINT sp_search_nav"); $db->execute();
        } catch (\Exception) {
            try { $db->query("ROLLBACK TO SAVEPOINT sp_search_nav"); $db->execute(); } catch (\Exception) {}
        }

        // Seed initial index if Pages/Blog are installed
        $this->reindex($db);
    }

    public function uninstall(\Core\Database\Connection $db): void
    {
        $db->query("DROP TABLE IF EXISTS search_index CASCADE");
        $db->execute();

        $db->query("DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'search')");
        $db->execute();

        $db->query("DELETE FROM permissions WHERE module = 'search'");
        $db->execute();
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $adm   = 'App\Modules\Search\Controllers\Admin\SearchAdminController';
        $front = 'App\Modules\Search\Controllers\Front\SearchController';

        $router->get('/admin/search',          $adm, 'index');
        $router->post('/admin/search/reindex', $adm, 'reindex');

        $router->get('/search', $front, 'index');
    }

    /**
     * Rebuild the index from scratch. Scheduled content is indexed ahead of its
     * publish date; visibleSql() keeps it out of results until it is live.
     */
    public function reindex(\Core\Database\Connection $db): void
    {
        $db->query('DELETE FROM search_index');
        $db->execute();

        if (self::tableExists($db, 'pages')) {
            $pages = \Core\Model::on($db, 'pages')
                ->select('id, title, content, slug')
                ->whereRaw("status IN ('published', 'scheduled')", [])
                ->whereNull('deleted_at')
                ->get() ?: [];
            foreach ($pages as $page) {
                $this->indexRow($db, 'page', $page, (string) ($page['content'] ?? ''), '/' . ltrim($page['slug'], '/'));
            }
        }

        if (self::tableExists($db, 'posts')) {
            $pathRow = \Core\Model::on($db, 'settings')
                ->select('value')->where('key', 'blog_base_path')->where('grp', 'blog')->get(1);
            $blogBase = rtrim('/' . trim($pathRow['value'] ?? 'blog', '/'), '/');

            $posts = \Core\Model::on($db, 'posts')
                ->select('id, title, body, excerpt, slug')
                ->whereRaw("status IN ('published', 'scheduled')", [])
                ->whereNull('deleted_at')
                ->get() ?: [];
            foreach ($posts as $post) {
                $body = ($post['body'] ?? '') . ' ' . ($post['excerpt'] ?? '');
                $this->indexRow($db, 'post', $post, $body, $blogBase . '/' . ltrim($post['slug'], '/'));
            }
        }
    }

    /**
     * Condition limiting search_index rows to content that is public right now,
     * so an item that was trashed, withdrawn, or expired after the last reindex
     * is never found.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    public static function visibleSql(\Core\Database\Connection $db): array
    {
        $parts = [];
        $binds = [];
        foreach (['page' => 'pages', 'post' => 'posts'] as $type => $table) {
            if (!self::tableExists($db, $table)) {
                continue;
            }
            [$live, $binds] = \App\CMS\Publication::live('src');
            $parts[] = "(content_type = '{$type}' AND EXISTS (SELECT 1 FROM {$table} src WHERE src.id = search_index.content_id AND {$live}))";
        }

        return [$parts === [] ? '(1 = 0)' : '(' . implode(' OR ', $parts) . ')', $binds];
    }

    private static function tableExists(\Core\Database\Connection $db, string $table): bool
    {
        $db->query("SELECT 1 AS found FROM information_schema.tables WHERE table_schema = 'public' AND table_name = :name");
        $db->arrayBind([':name' => $table]);

        return (bool) $db->single();
    }

    private function indexRow(\Core\Database\Connection $db, string $type, array $row, string $body, string $url): void
    {
        $db->query(
            'INSERT INTO search_index (content_type, content_id, title, body, url, indexed_at)
             VALUES (:type, :cid, :title, :body, :url, :at)
             ON CONFLICT (content_type, content_id) DO NOTHING'
        );
        $db->arrayBind([
            ':type'  => $type,
            ':cid'   => $row['id'],
            ':title' => $row['title'],
            ':body'  => trim(strip_tags($body)),
            ':url'   => $url,
            ':at'    => date('Y-m-d H:i:s'),
        ]);
        $db->execute();
    }
}
