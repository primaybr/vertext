<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory;

use App\CMS\ModuleInterface;
use App\Modules\ErpCore\Controllers\Api\ErpApiController;
use App\Modules\ErpCore\Roles;
use App\Modules\ErpCore\Sequence;
use Core\Database\Connection;

class Module implements ModuleInterface
{
    private const AUDIT = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP,
        created_by UUID, updated_by UUID, deleted_by UUID';

    public function install(Connection $db): void
    {
        $audit = self::AUDIT;
        $kinds = "'" . implode("', '", array_keys(Documents::KINDS)) . "'";
        foreach ([
            "CREATE TABLE IF NOT EXISTS erp_product_categories (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), name VARCHAR(100) NOT NULL UNIQUE, {$audit})",
            "CREATE TABLE IF NOT EXISTS erp_warehouses (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL, address VARCHAR(255) NOT NULL DEFAULT '', is_active BOOLEAN NOT NULL DEFAULT TRUE, {$audit})",

            "CREATE TABLE IF NOT EXISTS erp_products (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(200) NOT NULL, type VARCHAR(10) NOT NULL DEFAULT 'stock' CHECK (type IN ('stock', 'service')),
                category_id UUID REFERENCES erp_product_categories(id) ON DELETE RESTRICT, unit_id UUID NOT NULL REFERENCES erp_units(id) ON DELETE RESTRICT,
                barcode VARCHAR(60) NOT NULL DEFAULT '', description TEXT NOT NULL DEFAULT '',
                sales_price NUMERIC(19,4) NOT NULL DEFAULT 0 CHECK (sales_price >= 0), purchase_price NUMERIC(19,4) NOT NULL DEFAULT 0 CHECK (purchase_price >= 0),
                sales_tax_id UUID REFERENCES erp_taxes(id) ON DELETE RESTRICT, purchase_tax_id UUID REFERENCES erp_taxes(id) ON DELETE RESTRICT,
                min_stock NUMERIC(18,4) CHECK (min_stock > 0), low_announced_at TIMESTAMP, is_active BOOLEAN NOT NULL DEFAULT TRUE, {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_products_name_idx ON erp_products (name) WHERE deleted_at IS NULL',
            "CREATE UNIQUE INDEX IF NOT EXISTS erp_products_barcode_uidx ON erp_products (barcode) WHERE barcode <> '' AND deleted_at IS NULL",

            // One cost per product for the whole company; the row is also the lock for every movement of the product
            'CREATE TABLE IF NOT EXISTS erp_stock_totals (
                product_id UUID PRIMARY KEY REFERENCES erp_products(id) ON DELETE RESTRICT, quantity NUMERIC(18,4) NOT NULL DEFAULT 0 CHECK (quantity >= 0),
                value NUMERIC(19,4) NOT NULL DEFAULT 0 CHECK (value >= 0), average_cost NUMERIC(19,4) NOT NULL DEFAULT 0, last_move INTEGER NOT NULL DEFAULT 0)',
            'CREATE TABLE IF NOT EXISTS erp_stock_balances (
                product_id UUID NOT NULL REFERENCES erp_products(id) ON DELETE RESTRICT, warehouse_id UUID NOT NULL REFERENCES erp_warehouses(id) ON DELETE RESTRICT,
                quantity NUMERIC(18,4) NOT NULL CHECK (quantity >= 0), PRIMARY KEY (product_id, warehouse_id))',

            // Append-only. warehouse_quantity, total_quantity and total_value are the balances after the movement
            "CREATE TABLE IF NOT EXISTS erp_stock_moves (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                product_id UUID NOT NULL REFERENCES erp_products(id) ON DELETE RESTRICT, warehouse_id UUID NOT NULL REFERENCES erp_warehouses(id) ON DELETE RESTRICT,
                move_no INTEGER NOT NULL, move_date DATE NOT NULL, quantity NUMERIC(18,4) NOT NULL CHECK (quantity <> 0), value NUMERIC(19,4) NOT NULL,
                warehouse_quantity NUMERIC(18,4) NOT NULL, total_quantity NUMERIC(18,4) NOT NULL, total_value NUMERIC(19,4) NOT NULL,
                source_type VARCHAR(40) NOT NULL, source_id UUID NOT NULL, kind VARCHAR(40) NOT NULL, position SMALLINT NOT NULL,
                source_url VARCHAR(255) NOT NULL DEFAULT '', reference VARCHAR(100) NOT NULL DEFAULT '', description VARCHAR(255) NOT NULL DEFAULT '',
                reversal_of UUID UNIQUE REFERENCES erp_stock_moves(id) ON DELETE RESTRICT, {$audit},
                UNIQUE (product_id, move_no), UNIQUE (source_type, source_id, kind, position))",
            'CREATE INDEX IF NOT EXISTS erp_stock_moves_date_idx ON erp_stock_moves (move_date)',
            "CREATE OR REPLACE FUNCTION erp_guard_stock_move() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF current_setting('vertext.restoring', true) IS DISTINCT FROM 'on' THEN RAISE EXCEPTION 'Stock movements cannot be changed'; END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END $$",
            'DROP TRIGGER IF EXISTS erp_stock_moves_guard ON erp_stock_moves',
            'CREATE TRIGGER erp_stock_moves_guard BEFORE UPDATE OR DELETE ON erp_stock_moves FOR EACH ROW EXECUTE FUNCTION erp_guard_stock_move()',

            "CREATE TABLE IF NOT EXISTS erp_stock_documents (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                number VARCHAR(60) UNIQUE, kind VARCHAR(10) NOT NULL CHECK (kind IN ({$kinds})), document_date DATE NOT NULL,
                warehouse_id UUID NOT NULL REFERENCES erp_warehouses(id) ON DELETE RESTRICT, to_warehouse_id UUID REFERENCES erp_warehouses(id) ON DELETE RESTRICT,
                account_id UUID REFERENCES erp_accounts(id) ON DELETE RESTRICT, note VARCHAR(255) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'posted', 'reversed')), journal_id UUID REFERENCES erp_journals(id) ON DELETE RESTRICT,
                posted_at TIMESTAMP, posted_by UUID, reversed_on DATE, reversal_reason VARCHAR(150) NOT NULL DEFAULT '', {$audit},
                CHECK ((status = 'draft') = (number IS NULL)), CHECK ((kind = 'transfer') = (to_warehouse_id IS NOT NULL)))",
            "CREATE TABLE IF NOT EXISTS erp_stock_document_lines (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                document_id UUID NOT NULL REFERENCES erp_stock_documents(id) ON DELETE CASCADE, position SMALLINT NOT NULL,
                product_id UUID NOT NULL REFERENCES erp_products(id) ON DELETE RESTRICT,
                quantity NUMERIC(18,4) CHECK (quantity >= 0), expected NUMERIC(18,4), unit_cost NUMERIC(19,4) CHECK (unit_cost >= 0), value NUMERIC(19,4),
                note VARCHAR(255) NOT NULL DEFAULT '', {$audit}, UNIQUE (document_id, position))",

            "INSERT INTO erp_warehouses (code, name) SELECT 'MAIN', 'Main warehouse' WHERE NOT EXISTS (SELECT 1 FROM erp_warehouses)",
            "INSERT INTO permissions (name, slug, description, module) VALUES
                ('ERP Inventory - View', 'erp.inventory.view', 'See products, stock and its value', 'erp-inventory'),
                ('ERP Inventory - Products', 'erp.inventory.products', 'Create, edit and delete products and product categories', 'erp-inventory'),
                ('ERP Inventory - Draft', 'erp.inventory.draft', 'Prepare stock movements and counts for someone else to post', 'erp-inventory'),
                ('ERP Inventory - Post', 'erp.inventory.post', 'Post and reverse stock movements and counts', 'erp-inventory'),
                ('ERP Inventory - Warehouses', 'erp.inventory.warehouses', 'Create and edit warehouses', 'erp-inventory')
                ON CONFLICT (slug) DO NOTHING",
            "INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = 'administrator' AND p.module = 'erp-inventory' ON CONFLICT DO NOTHING",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Sequence::register($db, Products::SEQUENCE, 'Products', 'P{SEQ:5}', 'never');
        Sequence::register($db, Documents::SEQUENCE, 'Stock movements', 'SM/{YYYY}/{SEQ:5}', 'year');
        Roles::grant($db, 'erp-inventory');
    }

    /** Stock is part of the books, so its history has to be kept with them. */
    public function canUninstall(Connection $db): ?string
    {
        $db->query('SELECT EXISTS (SELECT 1 FROM erp_stock_moves) AS in_use');

        return $db->single()['in_use'] ? 'ERP Inventory cannot be uninstalled: it holds stock movements that belong to the books. Disable it instead.' : null;
    }

    public function uninstall(Connection $db): void
    {
        foreach ([
            'DROP TABLE IF EXISTS erp_stock_document_lines', 'DROP TABLE IF EXISTS erp_stock_documents', 'DROP TABLE IF EXISTS erp_stock_moves',
            'DROP TABLE IF EXISTS erp_stock_balances', 'DROP TABLE IF EXISTS erp_stock_totals', 'DROP TABLE IF EXISTS erp_products',
            'DROP TABLE IF EXISTS erp_warehouses', 'DROP TABLE IF EXISTS erp_product_categories', 'DROP FUNCTION IF EXISTS erp_guard_stock_move()',
            "DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'erp-inventory')",
            "DELETE FROM permissions WHERE module = 'erp-inventory'",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Sequence::remove($db, Products::SEQUENCE);
        Sequence::remove($db, Documents::SEQUENCE);
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $c          = 'App\\Modules\\ErpInventory\\Controllers\\Admin\\';
        $products   = $c . 'ProductsController';
        $documents  = $c . 'DocumentsController';
        $warehouses = $c . 'WarehousesController';
        $categories = $c . 'CategoriesController';
        $id         = '([a-f0-9\-]{36})';
        $kind       = '(' . implode('|', array_keys(Documents::KINDS)) . ')';
        $base       = '/admin/erp/inventory';

        $router->get( $base,                               $products, 'index');
        $router->get( "{$base}/value",                     $products, 'value');
        $router->get( "{$base}/products/search",           $products, 'search');
        $router->get( "{$base}/products/form",             $products, 'form');
        $router->post("{$base}/products/store",            $products, 'store');
        $router->get( "{$base}/products/{$id}",            $products, 'show');
        $router->get( "{$base}/products/{$id}/form",       $products, 'form');
        $router->post("{$base}/products/{$id}/update",     $products, 'store');
        $router->post("{$base}/products/{$id}/delete",     $products, 'delete');

        $router->get( "{$base}/documents",                 $documents, 'index');
        $router->get( "{$base}/documents/new/{$kind}",     $documents, 'form');
        $router->post("{$base}/documents/new/{$kind}",     $documents, 'store');
        $router->get( "{$base}/documents/{$id}",           $documents, 'show');
        $router->get( "{$base}/documents/{$id}/form",      $documents, 'editForm');
        $router->post("{$base}/documents/{$id}/update",    $documents, 'update');
        $router->post("{$base}/documents/{$id}/post",      $documents, 'post');
        $router->post("{$base}/documents/{$id}/delete",    $documents, 'delete');
        $router->get( "{$base}/documents/{$id}/reverse",   $documents, 'reverseForm');
        $router->post("{$base}/documents/{$id}/reverse",   $documents, 'reverse');

        $router->get( "{$base}/warehouses",                $warehouses, 'index');
        $router->get( "{$base}/warehouses/form",           $warehouses, 'form');
        $router->post("{$base}/warehouses/store",          $warehouses, 'store');
        $router->get( "{$base}/warehouses/{$id}/form",     $warehouses, 'form');
        $router->post("{$base}/warehouses/{$id}/update",   $warehouses, 'store');
        $router->post("{$base}/warehouses/{$id}/delete",   $warehouses, 'delete');

        $router->get( "{$base}/categories/form",           $categories, 'form');
        $router->post("{$base}/categories/store",          $categories, 'store');
        $router->get( "{$base}/categories/{$id}/form",     $categories, 'form');
        $router->post("{$base}/categories/{$id}/update",   $categories, 'store');
        $router->post("{$base}/categories/{$id}/delete",   $categories, 'delete');

        $api = 'App\\Modules\\ErpInventory\\Controllers\\Api\\';
        $id  = ErpApiController::ID;
        $router->get('/api/v1/erp/products',         $api . 'ProductsController', 'index');
        $router->get("/api/v1/erp/products/{$id}",  $api . 'ProductsController', 'show');
        $router->get('/api/v1/erp/stock',            $api . 'ProductsController', 'stock');
    }
}
