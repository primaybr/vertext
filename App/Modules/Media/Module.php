<?php

declare(strict_types=1);

namespace App\Modules\Media;

use App\CMS\ModuleInterface;

/**
 * Media Module - lifecycle class
 *
 * Provides a general-purpose media library.
 * Other modules can open /admin/media/picker in the CRUD modal and receive
 * a selected file via window.__vtxMediaPickerCallback(url, id).
 */
class Module implements ModuleInterface
{
    public function install(\Core\Database\Connection $db): void
    {
        // Detect users.id type so created_by/updated_by/deleted_by use a compatible type for JOINs
        $userIdType = 'UUID';
        try {
            $r = \Core\Model::on($db, 'information_schema.columns')
                ->select('data_type')->where('table_name', 'users')
                ->where('column_name', 'id')->where('table_schema', 'public')->get(1);
            if ($r && stripos($r['data_type'] ?? '', 'int') !== false) {
                $userIdType = 'BIGINT';
            }
        } catch (\Exception) {}

        $db->query("CREATE TABLE IF NOT EXISTS media_files (
            id             UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
            filename       VARCHAR(260) NOT NULL,
            original_name  VARCHAR(260) NOT NULL,
            mime_type      VARCHAR(100) NOT NULL,
            size           INT          NOT NULL DEFAULT 0,
            width          SMALLINT,
            height         SMALLINT,
            alt_text       VARCHAR(255),
            caption        TEXT,
            thumbnail_path VARCHAR(500),
            resized        BOOLEAN      DEFAULT FALSE,
            created_at     TIMESTAMP    DEFAULT NOW(),
            updated_at     TIMESTAMP    DEFAULT NOW(),
            deleted_at     TIMESTAMP,
            created_by     {$userIdType},
            updated_by     {$userIdType},
            deleted_by     {$userIdType}
        )");
        $db->execute();

        // Correct created_by type if table was created before this detection was added
        if ($userIdType === 'BIGINT') {
            try {
                $db->query("SAVEPOINT sp_fix_media_type"); $db->execute();
                $cr = \Core\Model::on($db, 'information_schema.columns')
                    ->select('data_type')->where('table_name', 'media_files')
                    ->where('column_name', 'created_by')->where('table_schema', 'public')->get(1);
                if ($cr && strtolower($cr['data_type'] ?? '') === 'uuid') {
                    $db->query("ALTER TABLE media_files DROP COLUMN IF EXISTS created_by"); $db->execute();
                    $db->query("ALTER TABLE media_files ADD COLUMN created_by BIGINT"); $db->execute();
                }
                $db->query("RELEASE SAVEPOINT sp_fix_media_type"); $db->execute();
            } catch (\Exception) {
                try { $db->query("ROLLBACK TO SAVEPOINT sp_fix_media_type"); $db->execute(); } catch (\Exception) {}
            }
        }

        // FKs added separately - survives when users.id type doesn't match UUID yet.
        // SAVEPOINT/ROLLBACK TO clears the aborted-transaction state on failure.
        try {
            $db->query("SAVEPOINT sp_media_users_fk"); $db->execute();
            $db->query("ALTER TABLE media_files DROP CONSTRAINT IF EXISTS media_files_created_by_fkey"); $db->execute();
            $db->query("ALTER TABLE media_files ADD CONSTRAINT media_files_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL"); $db->execute();
            $db->query("ALTER TABLE media_files DROP CONSTRAINT IF EXISTS media_files_updated_by_fkey"); $db->execute();
            $db->query("ALTER TABLE media_files ADD CONSTRAINT media_files_updated_by_fkey FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL"); $db->execute();
            $db->query("ALTER TABLE media_files DROP CONSTRAINT IF EXISTS media_files_deleted_by_fkey"); $db->execute();
            $db->query("ALTER TABLE media_files ADD CONSTRAINT media_files_deleted_by_fkey FOREIGN KEY (deleted_by) REFERENCES users(id) ON DELETE SET NULL"); $db->execute();
            $db->query("RELEASE SAVEPOINT sp_media_users_fk"); $db->execute();
        } catch (\Exception) {
            try { $db->query("ROLLBACK TO SAVEPOINT sp_media_users_fk"); $db->execute(); } catch (\Exception) {}
        }

        // v0.0.2: folders
        $db->query("CREATE TABLE IF NOT EXISTS media_folders (
            id         UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
            name       VARCHAR(150) NOT NULL,
            parent_id  UUID,
            created_at TIMESTAMP    DEFAULT NOW(),
            updated_at TIMESTAMP    DEFAULT NOW(),
            deleted_at TIMESTAMP,
            created_by {$userIdType},
            updated_by {$userIdType},
            deleted_by {$userIdType}
        )");
        $db->execute();

        // Upgrade columns for existing installations
        foreach ([
            "ALTER TABLE media_files ADD COLUMN IF NOT EXISTS thumbnail_path VARCHAR(500)",
            "ALTER TABLE media_files ADD COLUMN IF NOT EXISTS resized BOOLEAN DEFAULT FALSE",
            "ALTER TABLE media_files ADD COLUMN IF NOT EXISTS folder_id UUID",
            "ALTER TABLE media_files ADD COLUMN IF NOT EXISTS medium_path VARCHAR(500)",
        ] as $alterSql) {
            try {
                $db->query($alterSql);
                $db->execute();
            } catch (\Exception) {
                // Column already exists - safe to ignore
            }
        }

        $permSql = "INSERT INTO permissions (name, slug, description, module)
                    VALUES (:name, :slug, :desc, 'media')
                    ON CONFLICT (slug) DO NOTHING";
        foreach ([
            ['View Media',   'media.view',   'Browse and view media files'],
            ['Upload Media', 'media.upload', 'Upload new media files'],
            ['Edit Media',   'media.edit',   'Edit media file metadata (alt text, caption)'],
            ['Delete Media', 'media.delete', 'Delete media files'],
        ] as [$name, $slug, $desc]) {
            $db->query($permSql);
            $db->arrayBind([':name' => $name, ':slug' => $slug, ':desc' => $desc]);
            $db->execute();
        }

        $db->query(
            "INSERT INTO role_permissions (role_id, permission_id)
             SELECT r.id, p.id
             FROM   roles r, permissions p
             WHERE  r.slug = 'administrator' AND p.module = 'media'
             ON CONFLICT DO NOTHING"
        );
        $db->execute();

        // Create uploads directory and protect against PHP execution
        $uploadsDir = ROOT . 'Public' . DS . 'uploads' . DS . 'media';
        if (!is_dir($uploadsDir)) {
            mkdir($uploadsDir, 0755, true);
        }

        $htaccess = $uploadsDir . DS . '.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess,
                "Options -ExecCGI -Indexes\n" .
                "RemoveHandler .php .php3 .php4 .php5 .phtml .pl .py .jsp .asp .sh .cgi\n" .
                "RemoveType .php .phtml\n\n" .
                "<FilesMatch \"\\.(php[0-9]?|phtml|pl|py|jsp|asp|sh|cgi)$\">\n" .
                "    Require all denied\n" .
                "</FilesMatch>\n"
            );
        }
    }

    /** v0.1.1: a medium size of every image, made in the background for those already there. */
    public function upgrade(\Core\Database\Connection $db, string $fromVersion): void
    {
        $db->query('ALTER TABLE media_files ADD COLUMN IF NOT EXISTS medium_path VARCHAR(500)');
        $db->execute();
        \App\CMS\Jobs::push('media.medium', uniqueKey: 'media.medium', on: $db);
    }

    public function uninstall(\Core\Database\Connection $db): void
    {
        $db->query("DROP TABLE IF EXISTS media_files CASCADE");
        $db->execute();
        $db->query("DROP TABLE IF EXISTS media_folders CASCADE");
        $db->execute();

        $db->query("DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'media')");
        $db->execute();

        $db->query("DELETE FROM permissions WHERE module = 'media'");
        $db->execute();
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $c  = 'App\Modules\Media\Controllers\Admin\MediaController';
        $cp = 'App\Modules\Media\Controllers\Admin\MediaPickerController';

        $router->get('/admin/media',                               $c,  'index');
        $router->get('/admin/media/usage',                         $c,  'usage');
        $router->post('/admin/media/upload',                       $c,  'upload');
        $router->post('/admin/media/regen-thumbnails',             $c,  'regenThumbnails');
        $router->post('/admin/media/convert-png-to-webp',           $c,  'convertPngToWebp');
        $router->post('/admin/media/bulk',                         $c,  'bulk');
        $router->post('/admin/media/folders/store',                $c,  'storeFolder');
        $router->post('/admin/media/folders/([a-zA-Z0-9\-]+)/rename', $c, 'renameFolder');
        $router->post('/admin/media/folders/([a-zA-Z0-9\-]+)/delete', $c, 'deleteFolder');
        $router->get('/admin/media/([a-zA-Z0-9\-]+)/edit-form',   $c,  'editForm');
        $router->post('/admin/media/([a-zA-Z0-9\-]+)/update',     $c,  'update');
        $router->post('/admin/media/([a-zA-Z0-9\-]+)/edit-image', $c,  'editImage');
        $router->post('/admin/media/([a-zA-Z0-9\-]+)/delete',     $c,  'delete');

        $router->get('/admin/media/picker',           $cp, 'index');
    }
}
