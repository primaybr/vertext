<?php

declare(strict_types=1);

namespace App\Modules\ErpSales;

use App\CMS\ModuleInterface;
use App\Modules\ErpCore\Controllers\Api\ErpApiController;
use App\Modules\ErpCore\Roles;
use App\Modules\ErpCore\Sequence;
use Core\Database\Connection;

class Module implements ModuleInterface
{
    private const AUDIT = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP,
        created_by UUID, updated_by UUID, deleted_by UUID';

    private const SEQUENCES = [
        Orders::QUOTE_SEQUENCE => ['Quotes', 'QUO/{YYYY}/{SEQ:5}'], Orders::SEQUENCE => ['Sales orders', 'SO/{YYYY}/{SEQ:5}'],
        Deliveries::SEQUENCE['delivery'] => ['Deliveries', 'DO/{YYYY}/{SEQ:5}'], Deliveries::SEQUENCE['return'] => ['Returns from customers', 'RC/{YYYY}/{SEQ:5}'],
        Invoices::SEQUENCE['invoice'] => ['Invoices', 'INV/{YYYY}/{SEQ:5}'], Invoices::SEQUENCE['credit'] => ['Credit notes', 'CN/{YYYY}/{SEQ:5}'], Payments::SEQUENCE => ['Customer payments', 'RCP/{YYYY}/{SEQ:5}'],
    ];

    public function install(Connection $db): void
    {
        $audit = self::AUDIT;
        $line  = "position SMALLINT NOT NULL, product_id UUID REFERENCES erp_products(id) ON DELETE RESTRICT, account_id UUID REFERENCES erp_accounts(id) ON DELETE RESTRICT, is_stock BOOLEAN NOT NULL,
                description VARCHAR(255) NOT NULL, quantity NUMERIC(18,4) NOT NULL CHECK (quantity > 0), unit_price NUMERIC(19,4) NOT NULL CHECK (unit_price >= 0),
                discount NUMERIC(7,4) NOT NULL DEFAULT 0 CHECK (discount BETWEEN 0 AND 100), tax_id UUID REFERENCES erp_taxes(id) ON DELETE RESTRICT, net NUMERIC(19,4) NOT NULL";
        foreach ([
            "CREATE TABLE IF NOT EXISTS erp_sales_orders (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                quote_number VARCHAR(60) UNIQUE, number VARCHAR(60) UNIQUE, customer_id UUID NOT NULL REFERENCES erp_contacts(id) ON DELETE RESTRICT,
                order_date DATE NOT NULL, valid_until DATE, expected_on DATE, warehouse_id UUID NOT NULL REFERENCES erp_warehouses(id) ON DELETE RESTRICT,
                reference VARCHAR(100) NOT NULL DEFAULT '', note VARCHAR(1000) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'quoted', 'declined', 'pending', 'confirmed', 'closed', 'cancelled')),
                net NUMERIC(19,4) NOT NULL DEFAULT 0, tax NUMERIC(19,4) NOT NULL DEFAULT 0, total NUMERIC(19,4) NOT NULL DEFAULT 0, taxes JSONB NOT NULL DEFAULT '[]',
                customer_name VARCHAR(200) NOT NULL DEFAULT '', customer_address TEXT NOT NULL DEFAULT '', delivery_address TEXT NOT NULL DEFAULT '', confirmed_at TIMESTAMP, {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_sales_orders_customer_idx ON erp_sales_orders (customer_id)',
            "CREATE TABLE IF NOT EXISTS erp_sales_order_lines (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), order_id UUID NOT NULL REFERENCES erp_sales_orders(id) ON DELETE CASCADE, {$line},
                delivered_quantity NUMERIC(18,4) NOT NULL DEFAULT 0 CHECK (delivered_quantity BETWEEN 0 AND quantity), delivered_cost NUMERIC(19,4) NOT NULL DEFAULT 0,
                invoiced_quantity NUMERIC(18,4) NOT NULL DEFAULT 0 CHECK (invoiced_quantity BETWEEN 0 AND quantity), {$audit}, UNIQUE (order_id, position))",

            "CREATE TABLE IF NOT EXISTS erp_sales_deliveries (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                number VARCHAR(60) NOT NULL UNIQUE, kind VARCHAR(10) NOT NULL CHECK (kind IN ('delivery', 'return')), order_id UUID NOT NULL REFERENCES erp_sales_orders(id) ON DELETE RESTRICT,
                delivery_date DATE NOT NULL, warehouse_id UUID NOT NULL REFERENCES erp_warehouses(id) ON DELETE RESTRICT, reference VARCHAR(100) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'posted' CHECK (status IN ('posted', 'reversed')), journal_id UUID REFERENCES erp_journals(id) ON DELETE RESTRICT,
                reversed_on DATE, reversal_reason VARCHAR(150) NOT NULL DEFAULT '', {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_sales_deliveries_order_idx ON erp_sales_deliveries (order_id)',
            "CREATE TABLE IF NOT EXISTS erp_sales_delivery_lines (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), delivery_id UUID NOT NULL REFERENCES erp_sales_deliveries(id) ON DELETE CASCADE,
                order_line_id UUID NOT NULL REFERENCES erp_sales_order_lines(id) ON DELETE RESTRICT, quantity NUMERIC(18,4) NOT NULL CHECK (quantity > 0),
                cost NUMERIC(19,4) NOT NULL, {$audit}, UNIQUE (delivery_id, order_line_id))",

            "CREATE TABLE IF NOT EXISTS erp_sales_invoices (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                number VARCHAR(60) UNIQUE, kind VARCHAR(10) NOT NULL CHECK (kind IN ('invoice', 'credit')), customer_id UUID NOT NULL REFERENCES erp_contacts(id) ON DELETE RESTRICT,
                order_id UUID REFERENCES erp_sales_orders(id) ON DELETE RESTRICT, invoice_date DATE NOT NULL, due_on DATE NOT NULL, reference VARCHAR(100) NOT NULL DEFAULT '', note VARCHAR(1000) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'posted', 'reversed')),
                net NUMERIC(19,4) NOT NULL DEFAULT 0, tax NUMERIC(19,4) NOT NULL DEFAULT 0, rounding NUMERIC(19,4) NOT NULL DEFAULT 0, total NUMERIC(19,4) NOT NULL DEFAULT 0, taxes JSONB NOT NULL DEFAULT '[]',
                customer_name VARCHAR(200) NOT NULL DEFAULT '', customer_address TEXT NOT NULL DEFAULT '', customer_tax_number VARCHAR(40) NOT NULL DEFAULT '',
                journal_id UUID REFERENCES erp_journals(id) ON DELETE RESTRICT, receivable_line_id UUID REFERENCES erp_journal_lines(id) ON DELETE RESTRICT,
                reversed_on DATE, reversal_reason VARCHAR(150) NOT NULL DEFAULT '', paid_announced_at TIMESTAMP, {$audit}, CHECK ((status = 'draft') = (number IS NULL)))",
            'CREATE INDEX IF NOT EXISTS erp_sales_invoices_order_idx ON erp_sales_invoices (order_id)',
            'CREATE INDEX IF NOT EXISTS erp_sales_invoices_customer_idx ON erp_sales_invoices (customer_id)',
            "CREATE TABLE IF NOT EXISTS erp_sales_invoice_lines (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), invoice_id UUID NOT NULL REFERENCES erp_sales_invoices(id) ON DELETE CASCADE,
                order_line_id UUID REFERENCES erp_sales_order_lines(id) ON DELETE RESTRICT, {$line}, {$audit}, UNIQUE (invoice_id, position))",

            "CREATE TABLE IF NOT EXISTS erp_sales_payments (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                number VARCHAR(60) NOT NULL UNIQUE, customer_id UUID NOT NULL REFERENCES erp_contacts(id) ON DELETE RESTRICT, payment_date DATE NOT NULL,
                account_id UUID NOT NULL REFERENCES erp_accounts(id) ON DELETE RESTRICT, amount NUMERIC(19,4) NOT NULL CHECK (amount > 0), reference VARCHAR(100) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'posted' CHECK (status IN ('posted', 'reversed')), journal_id UUID REFERENCES erp_journals(id) ON DELETE RESTRICT,
                reversed_on DATE, reversal_reason VARCHAR(150) NOT NULL DEFAULT '', {$audit})",
            "CREATE TABLE IF NOT EXISTS erp_sales_payment_invoices (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), payment_id UUID NOT NULL REFERENCES erp_sales_payments(id) ON DELETE CASCADE,
                invoice_id UUID NOT NULL REFERENCES erp_sales_invoices(id) ON DELETE RESTRICT, amount NUMERIC(19,4) NOT NULL CHECK (amount > 0), {$audit}, UNIQUE (payment_id, invoice_id))",

            "INSERT INTO permissions (name, slug, description, module) VALUES
                ('ERP Sales - View', 'erp.sales.view', 'See quotes, orders, deliveries, invoices and customer payments', 'erp-sales'),
                ('ERP Sales - Orders', 'erp.sales.orders', 'Write quotes and orders, and confirm them', 'erp-sales'),
                ('ERP Sales - Approve', 'erp.sales.approve', 'Approve sales orders that need it', 'erp-sales'),
                ('ERP Sales - Credit', 'erp.sales.credit', 'Confirm orders above the credit limit of a customer', 'erp-sales'),
                ('ERP Sales - Deliver', 'erp.sales.deliver', 'Deliver goods and take them back', 'erp-sales'),
                ('ERP Sales - Invoices', 'erp.sales.invoices', 'Write, post and reverse invoices and credit notes', 'erp-sales'),
                ('ERP Sales - Payments', 'erp.sales.payments', 'Enter customer payments and reverse them', 'erp-sales')
                ON CONFLICT (slug) DO NOTHING",
            "INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = 'administrator' AND p.module = 'erp-sales' ON CONFLICT DO NOTHING",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        foreach (self::SEQUENCES as $code => [$name, $pattern]) {
            Sequence::register($db, $code, $name, $pattern, 'year');
        }
        Roles::grant($db, 'erp-sales');
    }

    public function upgrade(Connection $db, string $fromVersion): void
    {
        $db->query('ALTER TABLE erp_sales_invoices ADD COLUMN IF NOT EXISTS paid_announced_at TIMESTAMP');
        $db->execute();
        if (version_compare($fromVersion, '0.0.3', '<')) { // paid before the column existed, so this was announced already
            $db->query("UPDATE erp_sales_invoices i SET paid_announced_at = i.updated_at WHERE i.status = 'posted' AND i.kind = 'invoice' AND " . Invoices::OPEN . ' = 0');
            $db->execute();
        }
    }

    public function canUninstall(Connection $db): ?string
    {
        $db->query('SELECT EXISTS (SELECT 1 FROM erp_sales_orders WHERE number IS NOT NULL OR quote_number IS NOT NULL) OR EXISTS (SELECT 1 FROM erp_sales_invoices WHERE number IS NOT NULL) AS in_use');

        return $db->single()['in_use'] ? 'ERP Sales cannot be uninstalled: it holds numbered quotes, orders or invoices that have to be kept. Disable it instead.' : null;
    }

    public function uninstall(Connection $db): void
    {
        foreach (['payment_invoices', 'payments', 'invoice_lines', 'invoices', 'delivery_lines', 'deliveries', 'order_lines', 'orders'] as $table) {
            $db->query("DROP TABLE IF EXISTS erp_sales_{$table}");
            $db->execute();
        }
        foreach (["DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'erp-sales')", "DELETE FROM permissions WHERE module = 'erp-sales'"] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        foreach (array_keys(self::SEQUENCES) as $code) {
            Sequence::remove($db, $code);
        }
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $c          = 'App\\Modules\\ErpSales\\Controllers\\Admin\\';
        $orders     = $c . 'OrdersController';
        $deliveries = $c . 'DeliveriesController';
        $invoices   = $c . 'InvoicesController';
        $payments   = $c . 'PaymentsController';
        $id         = '([a-f0-9\-]{36})';
        $base       = '/admin/erp/sales';

        $router->get( $base,                                       $orders, 'index');
        $router->get( "{$base}/orders/form",                       $orders, 'form');
        $router->post("{$base}/orders/store",                      $orders, 'store');
        $router->get( "{$base}/orders/{$id}",                      $orders, 'show');
        $router->get( "{$base}/orders/{$id}/form",                 $orders, 'form');
        $router->post("{$base}/orders/{$id}/update",               $orders, 'store');
        $router->get( "{$base}/orders/{$id}/print",                $orders, 'print');
        $router->post("{$base}/orders/{$id}/(quote|decline|submit|draft|cancel|close|reopen|delete)", $orders, 'change');
        $router->get( "{$base}/orders/{$id}/(delivery|return)",    $deliveries, 'form');
        $router->post("{$base}/orders/{$id}/(delivery|return)",    $deliveries, 'store');

        $router->get( "{$base}/deliveries",                        $deliveries, 'index');
        $router->get( "{$base}/deliveries/{$id}",                  $deliveries, 'show');
        $router->get( "{$base}/deliveries/{$id}/print",            $deliveries, 'print');
        $router->get( "{$base}/deliveries/{$id}/reverse",          $deliveries, 'reversal');
        $router->post("{$base}/deliveries/{$id}/reverse",          $deliveries, 'reverse');

        $router->get( "{$base}/invoices",                          $invoices, 'index');
        $router->get( "{$base}/invoices/new/(invoice|credit)",     $invoices, 'form');
        $router->post("{$base}/invoices/new/(invoice|credit)",     $invoices, 'store');
        $router->get( "{$base}/invoices/{$id}",                    $invoices, 'show');
        $router->get( "{$base}/invoices/{$id}/form",               $invoices, 'editForm');
        $router->post("{$base}/invoices/{$id}/update",             $invoices, 'update');
        $router->get( "{$base}/invoices/{$id}/print",              $invoices, 'print');
        $router->post("{$base}/invoices/{$id}/post",               $invoices, 'post');
        $router->post("{$base}/invoices/{$id}/delete",             $invoices, 'delete');
        $router->get( "{$base}/invoices/{$id}/reverse",            $invoices, 'reversal');
        $router->post("{$base}/invoices/{$id}/reverse",            $invoices, 'reverse');
        $router->get( "{$base}/invoices/{$id}/pay",                $payments, 'form');
        $router->post("{$base}/invoices/{$id}/pay",                $payments, 'store');

        $router->get( "{$base}/payments",                          $payments, 'index');
        $router->get( "{$base}/payments/{$id}",                    $payments, 'show');
        $router->get( "{$base}/payments/{$id}/reverse",            $payments, 'reversal');
        $router->post("{$base}/payments/{$id}/reverse",            $payments, 'reverse');

        $api = 'App\\Modules\\ErpSales\\Controllers\\Api\\';
        $id  = ErpApiController::ID;
        $router->get( '/api/v1/erp/sales-orders',        $api . 'OrdersController', 'index');
        $router->post('/api/v1/erp/sales-orders',        $api . 'OrdersController', 'store');
        $router->get( "/api/v1/erp/sales-orders/{$id}", $api . 'OrdersController', 'show');
        $router->get( '/api/v1/erp/invoices',            $api . 'InvoicesController', 'index');
        $router->get( "/api/v1/erp/invoices/{$id}",     $api . 'InvoicesController', 'show');
    }
}
