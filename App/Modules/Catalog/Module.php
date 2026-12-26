<?php

declare(strict_types=1);

namespace App\Modules\Catalog;

use App\CMS\ModuleInterface;
use Core\Database\Connection;

/**
 * Products, categories and units. The tables are named erp_ because they come from the ERP modules of 0.1.9;
 * where those are installed, this module takes over their tables as they are.
 */
class Module implements ModuleInterface
{
    private const AUDIT = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP,
        created_by UUID, updated_by UUID, deleted_by UUID';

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
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), name VARCHAR(100) NOT NULL UNIQUE, {$audit})",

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
    }

    public function uninstall(Connection $db): void
    {
        foreach ([
            'DROP TABLE IF EXISTS erp_products', 'DROP TABLE IF EXISTS erp_product_categories', 'DROP TABLE IF EXISTS erp_units',
            "DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'catalog')",
            "DELETE FROM permissions WHERE module = 'catalog'",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $c    = 'App\\Modules\\Catalog\\Controllers\\Admin\\';
        $id   = '([a-f0-9\-]{36})';
        $base = '/admin/catalog';

        $router->get($base, $c . 'ProductsController', 'index');
        $router->get("{$base}/categories", $c . 'CategoriesController', 'index');
        $router->get("{$base}/units", $c . 'UnitsController', 'index');
        foreach (['products' => 'ProductsController', 'categories' => 'CategoriesController', 'units' => 'UnitsController'] as $path => $controller) {
            $router->get( "{$base}/{$path}/form",         $c . $controller, 'form');
            $router->post("{$base}/{$path}/store",        $c . $controller, 'store');
            $router->get( "{$base}/{$path}/{$id}/form",   $c . $controller, 'form');
            $router->post("{$base}/{$path}/{$id}/update", $c . $controller, 'store');
            $router->post("{$base}/{$path}/{$id}/delete", $c . $controller, 'delete');
        }
    }
}
