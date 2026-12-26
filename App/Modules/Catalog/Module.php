<?php

declare(strict_types=1);

namespace App\Modules\Catalog;

use App\CMS\ModuleInterface;
use App\CMS\Slug;
use App\Controllers\Api\V1\ScopedApiController;
use Core\Database\Connection;
use Core\Model;
use Core\Utilities\Text\Str;

/**
 * Products, categories and units. The tables are named erp_ because they come from the ERP modules of 0.1.9;
 * where those are installed, this module takes over their tables as they are.
 */
class Module implements ModuleInterface
{
    private const AUDIT = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP,
        created_by UUID, updated_by UUID, deleted_by UUID';

    /** Added in 0.0.2: category tree, details, images, and products with variants */
    private const FEATURES = [
        "ALTER TABLE erp_product_categories ADD COLUMN IF NOT EXISTS parent_id UUID REFERENCES erp_product_categories(id) ON DELETE RESTRICT,
            ADD COLUMN IF NOT EXISTS slug VARCHAR(120) NOT NULL DEFAULT '', ADD COLUMN IF NOT EXISTS image_id UUID, ADD COLUMN IF NOT EXISTS position SMALLINT NOT NULL DEFAULT 0",
        'ALTER TABLE erp_product_categories DROP CONSTRAINT IF EXISTS erp_product_categories_name_key', // unique within its parent now
        "CREATE UNIQUE INDEX IF NOT EXISTS erp_product_categories_name_uidx ON erp_product_categories (COALESCE(parent_id, '00000000-0000-0000-0000-000000000000'), name)",

        "CREATE TABLE IF NOT EXISTS catalog_product_groups (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            name VARCHAR(100) NOT NULL, description TEXT NOT NULL DEFAULT '', brand VARCHAR(100) NOT NULL DEFAULT '',
            category_id UUID REFERENCES erp_product_categories(id) ON DELETE RESTRICT,
            options JSONB NOT NULL DEFAULT '[]', specifications JSONB NOT NULL DEFAULT '[]', images JSONB NOT NULL DEFAULT '[]', " . self::AUDIT . ')',
        'CREATE UNIQUE INDEX IF NOT EXISTS catalog_product_groups_name_uidx ON catalog_product_groups (LOWER(name)) WHERE deleted_at IS NULL',

        "ALTER TABLE erp_products ADD COLUMN IF NOT EXISTS brand VARCHAR(100) NOT NULL DEFAULT '', ADD COLUMN IF NOT EXISTS weight NUMERIC(12,3),
            ADD COLUMN IF NOT EXISTS length NUMERIC(8,2), ADD COLUMN IF NOT EXISTS width NUMERIC(8,2), ADD COLUMN IF NOT EXISTS height NUMERIC(8,2),
            ADD COLUMN IF NOT EXISTS specifications JSONB NOT NULL DEFAULT '[]', ADD COLUMN IF NOT EXISTS images JSONB NOT NULL DEFAULT '[]',
            ADD COLUMN IF NOT EXISTS group_id UUID REFERENCES catalog_product_groups(id) ON DELETE RESTRICT, ADD COLUMN IF NOT EXISTS option_values JSONB",
        'CREATE UNIQUE INDEX IF NOT EXISTS erp_products_variant_uidx ON erp_products (group_id, option_values) WHERE group_id IS NOT NULL AND deleted_at IS NULL',
        'CREATE INDEX IF NOT EXISTS erp_products_category_idx ON erp_products (category_id)',
    ];

    public function install(Connection $db): void
    {
        $audit = self::AUDIT;
        foreach ([
            "CREATE TABLE IF NOT EXISTS erp_units (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(20) NOT NULL, name VARCHAR(100) NOT NULL,
                decimals SMALLINT NOT NULL DEFAULT 0 CHECK (decimals BETWEEN 0 AND 4), {$audit})",
            'CREATE UNIQUE INDEX IF NOT EXISTS erp_units_code_uidx ON erp_units (code) WHERE deleted_at IS NULL',
            "INSERT INTO erp_units (code, name, decimals)
                SELECT * FROM (VALUES ('PCS', 'Pieces', 0), ('SET', 'Set', 0), ('BOX', 'Box', 0), ('KG', 'Kilogram', 3), ('L', 'Litre', 3), ('M', 'Metre', 2), ('HOUR', 'Hour', 2), ('DAY', 'Day', 2)) AS common
                WHERE NOT EXISTS (SELECT 1 FROM erp_units)",
            "CREATE TABLE IF NOT EXISTS erp_product_categories (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), name VARCHAR(100) NOT NULL, {$audit})",

            "CREATE TABLE IF NOT EXISTS erp_products (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(200) NOT NULL, type VARCHAR(10) NOT NULL DEFAULT 'stock' CHECK (type IN ('stock', 'service')),
                category_id UUID REFERENCES erp_product_categories(id) ON DELETE RESTRICT, unit_id UUID NOT NULL REFERENCES erp_units(id) ON DELETE RESTRICT,
                barcode VARCHAR(60) NOT NULL DEFAULT '', description TEXT NOT NULL DEFAULT '',
                sales_price NUMERIC(19,4) NOT NULL DEFAULT 0 CHECK (sales_price >= 0), is_active BOOLEAN NOT NULL DEFAULT TRUE, {$audit})",
            // Set by the module that counts something in the unit of the product, such as stock
            'ALTER TABLE erp_products ADD COLUMN IF NOT EXISTS has_history BOOLEAN NOT NULL DEFAULT FALSE',
            'CREATE INDEX IF NOT EXISTS erp_products_name_idx ON erp_products (name) WHERE deleted_at IS NULL',
            "CREATE UNIQUE INDEX IF NOT EXISTS erp_products_barcode_uidx ON erp_products (barcode) WHERE barcode <> '' AND deleted_at IS NULL",

            ...self::FEATURES,

            "INSERT INTO permissions (name, slug, description, module) VALUES
                ('Catalog - View', 'catalog.view', 'See products, categories and units', 'catalog'),
                ('Catalog - Manage', 'catalog.manage', 'Create, edit and delete products, categories and units', 'catalog')
                ON CONFLICT (slug) DO NOTHING",
            "INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = 'administrator' AND p.module = 'catalog' ON CONFLICT DO NOTHING",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        self::nameCategorySlugs($db);
    }

    public function upgrade(Connection $db, string $fromVersion): void
    {
        foreach (self::FEATURES as $sql) {
            $db->query($sql);
            $db->execute();
        }
        self::nameCategorySlugs($db);
    }

    public function uninstall(Connection $db): void
    {
        foreach ([
            'DROP TABLE IF EXISTS erp_products', 'DROP TABLE IF EXISTS catalog_product_groups', 'DROP TABLE IF EXISTS erp_product_categories', 'DROP TABLE IF EXISTS erp_units',
            "DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'catalog')",
            "DELETE FROM permissions WHERE module = 'catalog'",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
    }

    /** Categories from before 0.0.2 have no slug yet. */
    private static function nameCategorySlugs(Connection $db): void
    {
        $db->query("SELECT id, name FROM erp_product_categories WHERE slug = '' ORDER BY name");
        foreach ($db->resultSet() ?: [] as $category) {
            $slug = Slug::unique('erp_product_categories', Str::slug($category['name']) ?: 'category', $category['id'], [], $db);
            Model::on($db, 'erp_product_categories')->where('id', $category['id'])->update(['slug' => $slug]);
        }
        $db->query("CREATE UNIQUE INDEX IF NOT EXISTS erp_product_categories_slug_uidx ON erp_product_categories (slug)");
        $db->execute();
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $c    = 'App\\Modules\\Catalog\\Controllers\\Admin\\';
        $id   = '([a-f0-9\-]{36})';
        $base = '/admin/catalog';

        $router->get($base, $c . 'ProductsController', 'index');
        $router->get("{$base}/export",          $c . 'ProductsController', 'export');
        $router->get("{$base}/import",          $c . 'ProductsController', 'importForm');
        $router->post("{$base}/import",         $c . 'ProductsController', 'import');
        $router->get("{$base}/products/search", $c . 'ProductsController', 'search');
        $router->get("{$base}/groups",          $c . 'GroupsController', 'index');
        $router->get("{$base}/groups/{$id}",    $c . 'GroupsController', 'show');
        foreach (['variants' => 'variants', 'attach' => 'attach'] as $path => $method) {
            $router->get( "{$base}/groups/{$id}/{$path}", $c . 'GroupsController', $method . 'Form');
            $router->post("{$base}/groups/{$id}/{$path}", $c . 'GroupsController', $method);
        }
        $router->post("{$base}/groups/{$id}/detach/{$id}", $c . 'GroupsController', 'detach');
        $router->get("{$base}/categories", $c . 'CategoriesController', 'index');
        $router->get("{$base}/units", $c . 'UnitsController', 'index');
        foreach (['products' => 'ProductsController', 'groups' => 'GroupsController', 'categories' => 'CategoriesController', 'units' => 'UnitsController'] as $path => $controller) {
            $router->get( "{$base}/{$path}/form",         $c . $controller, 'form');
            $router->post("{$base}/{$path}/store",        $c . $controller, 'store');
            $router->get( "{$base}/{$path}/{$id}/form",   $c . $controller, 'form');
            $router->post("{$base}/{$path}/{$id}/update", $c . $controller, 'store');
            $router->post("{$base}/{$path}/{$id}/delete", $c . $controller, 'delete');
        }

        $api = 'App\\Modules\\Catalog\\Controllers\\Api\\CatalogController';
        $id  = ScopedApiController::ID;
        $router->get('/api/v1/catalog/products',        $api, 'products');
        $router->get("/api/v1/catalog/products/{$id}", $api, 'product');
        $router->get('/api/v1/catalog/groups',          $api, 'groups');
        $router->get("/api/v1/catalog/groups/{$id}",   $api, 'showGroup');
        $router->get('/api/v1/catalog/categories',      $api, 'categories');
    }
}
