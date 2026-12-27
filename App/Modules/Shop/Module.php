<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\ModuleInterface;
use App\CMS\Roles;
use App\Modules\ThemeCustomizer\Templates;
use Core\Database\Connection;

/** How the products of the Catalog module are presented on the site, and where they can be bought. */
class Module implements ModuleInterface
{
    public function install(Connection $db): void
    {
        $audit = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP, created_by UUID, updated_by UUID, deleted_by UUID';
        foreach ([
            // A product or a group of variants; item_id is the one that is set
            "CREATE TABLE IF NOT EXISTS shop_listings (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                product_id UUID REFERENCES erp_products(id) ON DELETE CASCADE, group_id UUID REFERENCES catalog_product_groups(id) ON DELETE CASCADE,
                item_id UUID GENERATED ALWAYS AS (COALESCE(group_id, product_id)) STORED UNIQUE,
                slug VARCHAR(160) NOT NULL, former_slugs JSONB NOT NULL DEFAULT '[]', status VARCHAR(10) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'published')),
                badge VARCHAR(24) NOT NULL DEFAULT '', seo_title VARCHAR(150) NOT NULL DEFAULT '', seo_description VARCHAR(300) NOT NULL DEFAULT '', published_at TIMESTAMP, {$audit},
                CHECK ((product_id IS NULL) <> (group_id IS NULL)))",
            'CREATE UNIQUE INDEX IF NOT EXISTS shop_listings_slug_uidx ON shop_listings (slug)',

            // For each product or variant. Without a price of its own, the price of the catalogue applies
            "CREATE TABLE IF NOT EXISTS shop_prices (
                product_id UUID PRIMARY KEY REFERENCES erp_products(id) ON DELETE CASCADE,
                price NUMERIC(19,4) CHECK (price > 0), sale_price NUMERIC(19,4) CHECK (sale_price > 0), sale_from TIMESTAMP, sale_until TIMESTAMP, {$audit})",

            "CREATE TABLE IF NOT EXISTS shop_collections (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                name VARCHAR(100) NOT NULL, slug VARCHAR(120) NOT NULL, description TEXT NOT NULL DEFAULT '', image_id UUID, position SMALLINT NOT NULL DEFAULT 0,
                is_published BOOLEAN NOT NULL DEFAULT TRUE, rules JSONB, {$audit})",
            'CREATE UNIQUE INDEX IF NOT EXISTS shop_collections_slug_uidx ON shop_collections (slug) WHERE deleted_at IS NULL',
            'CREATE TABLE IF NOT EXISTS shop_collection_items (
                collection_id UUID NOT NULL REFERENCES shop_collections(id) ON DELETE CASCADE, listing_id UUID NOT NULL REFERENCES shop_listings(id) ON DELETE CASCADE,
                position SMALLINT NOT NULL DEFAULT 0, PRIMARY KEY (collection_id, listing_id))',

            "CREATE TABLE IF NOT EXISTS shop_channels (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                name VARCHAR(60) NOT NULL, slug VARCHAR(60) NOT NULL UNIQUE, hosts JSONB NOT NULL DEFAULT '[]', position SMALLINT NOT NULL DEFAULT 0, is_active BOOLEAN NOT NULL DEFAULT TRUE, {$audit})",
            // Without product_id, a link is for all variants that have none of their own
            "CREATE TABLE IF NOT EXISTS shop_channel_links (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                channel_id UUID NOT NULL REFERENCES shop_channels(id) ON DELETE CASCADE, listing_id UUID NOT NULL REFERENCES shop_listings(id) ON DELETE CASCADE,
                product_id UUID REFERENCES erp_products(id) ON DELETE CASCADE, url VARCHAR(500) NOT NULL, price NUMERIC(19,4) CHECK (price > 0), {$audit})",
            "CREATE UNIQUE INDEX IF NOT EXISTS shop_channel_links_uidx ON shop_channel_links (listing_id, channel_id, COALESCE(product_id, '00000000-0000-0000-0000-000000000000'))",

            // Totals per day. Without channel_id, how often the page of the product was seen
            'CREATE TABLE IF NOT EXISTS shop_visits (
                day DATE NOT NULL, listing_id UUID NOT NULL REFERENCES shop_listings(id) ON DELETE CASCADE, channel_id UUID REFERENCES shop_channels(id) ON DELETE CASCADE,
                total INTEGER NOT NULL DEFAULT 1)',
            "CREATE UNIQUE INDEX IF NOT EXISTS shop_visits_uidx ON shop_visits (day, listing_id, COALESCE(channel_id, '00000000-0000-0000-0000-000000000000'))",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Channels::seed($db);
        Settings::seed($db);

        $this->addPermissions($db);
    }

    /** 0.0.2 has a customizer with a permission and a role of its own. */
    public function upgrade(Connection $db, string $fromVersion): void
    {
        $this->addPermissions($db);
    }

    /** Add the permissions that do not exist yet, and give these to the administrators and the roles of this module. */
    private function addPermissions(Connection $db): void
    {
        $new = [];
        foreach (json_decode((string) file_get_contents(__DIR__ . '/module.json'), true, flags: JSON_THROW_ON_ERROR)['permissions'] as $slug => $permission) {
            $db->query("INSERT INTO permissions (name, slug, description, module) VALUES (:name, :slug, :description, 'shop') ON CONFLICT (slug) DO NOTHING RETURNING id");
            $db->arrayBind([':name' => $permission['label'], ':slug' => $slug, ':description' => $permission['description']]);
            if ($row = $db->single()) {
                $new[$slug] = $row['id'];
            }
        }
        foreach ($new as $id) {
            $db->query("INSERT INTO role_permissions (role_id, permission_id) SELECT id, CAST(:permission AS UUID) FROM roles WHERE slug = 'administrator' ON CONFLICT DO NOTHING");
            $db->arrayBind([':permission' => $id]);
            $db->execute();
        }
        Roles::grant($db, 'shop', array_keys($new));
    }

    public function uninstall(Connection $db): void
    {
        foreach ([
            'DROP TABLE IF EXISTS shop_visits', 'DROP TABLE IF EXISTS shop_channel_links', 'DROP TABLE IF EXISTS shop_channels', 'DROP TABLE IF EXISTS shop_collection_items',
            'DROP TABLE IF EXISTS shop_collections', 'DROP TABLE IF EXISTS shop_prices', 'DROP TABLE IF EXISTS shop_listings',
            "DELETE FROM settings WHERE grp = 'shop'",
            "DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'shop')",
            "DELETE FROM permissions WHERE module = 'shop'",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Templates::forget($db, 'shop');
        Roles::remove($db, 'shop');
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $c    = 'App\\Modules\\Shop\\Controllers\\Admin\\';
        $id   = '([a-f0-9\-]{36})';
        $base = '/admin/shop';

        $router->get($base, $c . 'ListingsController', 'index');
        $router->get("{$base}/listings/search", $c . 'ListingsController', 'search');
        foreach (['publish-many' => 'publishMany', 'sale' => 'sale', 'links' => 'importLinks'] as $path => $method) {
            $router->get( "{$base}/{$path}", $c . 'ListingsController', $method . 'Form');
            $router->post("{$base}/{$path}", $c . 'ListingsController', $method);
        }
        $router->get("{$base}/links/export", $c . 'ListingsController', 'exportLinks');
        foreach (['listing' => 'listing', 'prices' => 'prices', 'links' => 'links'] as $path => $method) {
            $router->get( "{$base}/items/{$id}/{$path}", $c . 'ListingsController', $method . 'Form');
            $router->post("{$base}/items/{$id}/{$path}", $c . 'ListingsController', $method);
        }
        $router->post("{$base}/items/{$id}/publish",   $c . 'ListingsController', 'publish');
        $router->post("{$base}/items/{$id}/unpublish", $c . 'ListingsController', 'unpublish');

        foreach (['collections' => 'CollectionsController', 'channels' => 'ChannelsController'] as $path => $controller) {
            $router->get( "{$base}/{$path}",              $c . $controller, 'index');
            $router->get( "{$base}/{$path}/form",         $c . $controller, 'form');
            $router->post("{$base}/{$path}/store",        $c . $controller, 'store');
            $router->get( "{$base}/{$path}/{$id}/form",   $c . $controller, 'form');
            $router->post("{$base}/{$path}/{$id}/update", $c . $controller, 'store');
            $router->post("{$base}/{$path}/{$id}/delete", $c . $controller, 'delete');
        }
        $router->get( "{$base}/collections/{$id}/products", $c . 'CollectionsController', 'productsForm');
        $router->post("{$base}/collections/{$id}/products", $c . 'CollectionsController', 'products');
        $router->get( "{$base}/setup",          $c . 'SetupController', 'form');
        $router->post("{$base}/setup",          $c . 'SetupController', 'run');
        $router->post("{$base}/samples/delete", $c . 'SetupController', 'removeSamples');
        $router->get( "{$base}/reports",  $c . 'ReportsController', 'index');
        $router->get( "{$base}/settings", $c . 'SettingsController', 'index');
        $router->post("{$base}/settings", $c . 'SettingsController', 'save');

        $front = 'App\\Modules\\Shop\\Controllers\\Front\\ShopController';
        $slug  = '([a-z0-9][a-z0-9\-]*)';
        $router->get('/shop',                      $front, 'index');
        $router->get('/shop/products',             $front, 'products');
        $router->get("/shop/category/{$slug}",     $front, 'category');
        $router->get("/shop/collection/{$slug}",   $front, 'collection');
        $router->get("/shop/product/{$slug}",      $front, 'product');
        $router->get('/shop/compare',              $front, 'compare');
        $router->get('/shop/cards',                $front, 'cards');
        $router->get('/shop/visit',                $front, 'visit');
    }
}
