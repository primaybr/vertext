<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing;

use App\CMS\ModuleInterface;
use App\Modules\ErpCore\Roles;
use App\Modules\ErpCore\Sequence;
use Core\Database\Connection;

class Module implements ModuleInterface
{
    private const AUDIT = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP,
        created_by UUID, updated_by UUID, deleted_by UUID';

    private const SEQUENCES = [
        Orders::SEQUENCE => ['Purchase orders', 'PO/{YYYY}/{SEQ:5}'], Receipts::SEQUENCE['receipt'] => ['Goods receipts', 'GR/{YYYY}/{SEQ:5}'], Receipts::SEQUENCE['return'] => ['Returns to suppliers', 'RS/{YYYY}/{SEQ:5}'],
        Bills::SEQUENCE['bill'] => ['Supplier bills', 'BILL/{YYYY}/{SEQ:5}'], Bills::SEQUENCE['credit'] => ['Supplier credit notes', 'SCN/{YYYY}/{SEQ:5}'], Payments::SEQUENCE => ['Supplier payments', 'PAY/{YYYY}/{SEQ:5}'],
    ];

    public function install(Connection $db): void
    {
        $audit = self::AUDIT;
        $line  = "position SMALLINT NOT NULL, product_id UUID REFERENCES erp_products(id) ON DELETE RESTRICT, account_id UUID REFERENCES erp_accounts(id) ON DELETE RESTRICT, is_stock BOOLEAN NOT NULL,
                description VARCHAR(255) NOT NULL, quantity NUMERIC(18,4) NOT NULL CHECK (quantity > 0), unit_price NUMERIC(19,4) NOT NULL CHECK (unit_price >= 0),
                discount NUMERIC(7,4) NOT NULL DEFAULT 0 CHECK (discount BETWEEN 0 AND 100), tax_id UUID REFERENCES erp_taxes(id) ON DELETE RESTRICT, net NUMERIC(19,4) NOT NULL";
        foreach ([
            "CREATE TABLE IF NOT EXISTS erp_purchase_orders (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                number VARCHAR(60) UNIQUE, supplier_id UUID NOT NULL REFERENCES erp_contacts(id) ON DELETE RESTRICT, order_date DATE NOT NULL, expected_on DATE,
                warehouse_id UUID NOT NULL REFERENCES erp_warehouses(id) ON DELETE RESTRICT, reference VARCHAR(100) NOT NULL DEFAULT '', note VARCHAR(1000) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'pending', 'confirmed', 'closed', 'cancelled')),
                net NUMERIC(19,4) NOT NULL DEFAULT 0, tax NUMERIC(19,4) NOT NULL DEFAULT 0, total NUMERIC(19,4) NOT NULL DEFAULT 0, taxes JSONB NOT NULL DEFAULT '[]',
                supplier_name VARCHAR(200) NOT NULL DEFAULT '', supplier_address TEXT NOT NULL DEFAULT '', confirmed_at TIMESTAMP, {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_purchase_orders_supplier_idx ON erp_purchase_orders (supplier_id)',
            "CREATE TABLE IF NOT EXISTS erp_purchase_order_lines (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), order_id UUID NOT NULL REFERENCES erp_purchase_orders(id) ON DELETE CASCADE, {$line},
                received_quantity NUMERIC(18,4) NOT NULL DEFAULT 0 CHECK (received_quantity BETWEEN 0 AND quantity), received_value NUMERIC(19,4) NOT NULL DEFAULT 0,
                billed_quantity NUMERIC(18,4) NOT NULL DEFAULT 0 CHECK (billed_quantity BETWEEN 0 AND quantity), billed_value NUMERIC(19,4) NOT NULL DEFAULT 0, {$audit}, UNIQUE (order_id, position))",

            "CREATE TABLE IF NOT EXISTS erp_purchase_receipts (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                number VARCHAR(60) NOT NULL UNIQUE, kind VARCHAR(10) NOT NULL CHECK (kind IN ('receipt', 'return')), order_id UUID NOT NULL REFERENCES erp_purchase_orders(id) ON DELETE RESTRICT,
                receipt_date DATE NOT NULL, warehouse_id UUID NOT NULL REFERENCES erp_warehouses(id) ON DELETE RESTRICT, reference VARCHAR(100) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'posted' CHECK (status IN ('posted', 'reversed')), journal_id UUID REFERENCES erp_journals(id) ON DELETE RESTRICT,
                reversed_on DATE, reversal_reason VARCHAR(150) NOT NULL DEFAULT '', {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_purchase_receipts_order_idx ON erp_purchase_receipts (order_id)',
            "CREATE TABLE IF NOT EXISTS erp_purchase_receipt_lines (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), receipt_id UUID NOT NULL REFERENCES erp_purchase_receipts(id) ON DELETE CASCADE,
                order_line_id UUID NOT NULL REFERENCES erp_purchase_order_lines(id) ON DELETE RESTRICT, quantity NUMERIC(18,4) NOT NULL CHECK (quantity > 0),
                value NUMERIC(19,4) NOT NULL, {$audit}, UNIQUE (receipt_id, order_line_id))",

            "CREATE TABLE IF NOT EXISTS erp_purchase_bills (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                number VARCHAR(60) UNIQUE, kind VARCHAR(10) NOT NULL CHECK (kind IN ('bill', 'credit')), supplier_id UUID NOT NULL REFERENCES erp_contacts(id) ON DELETE RESTRICT,
                order_id UUID REFERENCES erp_purchase_orders(id) ON DELETE RESTRICT, bill_date DATE NOT NULL, due_on DATE NOT NULL, reference VARCHAR(100) NOT NULL, note VARCHAR(1000) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'posted', 'reversed')),
                net NUMERIC(19,4) NOT NULL DEFAULT 0, tax NUMERIC(19,4) NOT NULL DEFAULT 0, rounding NUMERIC(19,4) NOT NULL DEFAULT 0, total NUMERIC(19,4) NOT NULL DEFAULT 0, taxes JSONB NOT NULL DEFAULT '[]',
                journal_id UUID REFERENCES erp_journals(id) ON DELETE RESTRICT, payable_line_id UUID REFERENCES erp_journal_lines(id) ON DELETE RESTRICT,
                reversed_on DATE, reversal_reason VARCHAR(150) NOT NULL DEFAULT '', {$audit}, CHECK ((status = 'draft') = (number IS NULL)))",
            'CREATE INDEX IF NOT EXISTS erp_purchase_bills_order_idx ON erp_purchase_bills (order_id)',
            "CREATE UNIQUE INDEX IF NOT EXISTS erp_purchase_bills_reference_uidx ON erp_purchase_bills (supplier_id, kind, LOWER(reference)) WHERE status = 'posted'",
            "CREATE TABLE IF NOT EXISTS erp_purchase_bill_lines (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), bill_id UUID NOT NULL REFERENCES erp_purchase_bills(id) ON DELETE CASCADE,
                order_line_id UUID REFERENCES erp_purchase_order_lines(id) ON DELETE RESTRICT, {$line}, cleared NUMERIC(19,4), {$audit}, UNIQUE (bill_id, position))",

            "CREATE TABLE IF NOT EXISTS erp_purchase_payments (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                number VARCHAR(60) NOT NULL UNIQUE, supplier_id UUID NOT NULL REFERENCES erp_contacts(id) ON DELETE RESTRICT, payment_date DATE NOT NULL,
                account_id UUID NOT NULL REFERENCES erp_accounts(id) ON DELETE RESTRICT, amount NUMERIC(19,4) NOT NULL CHECK (amount > 0), reference VARCHAR(100) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'posted' CHECK (status IN ('posted', 'reversed')), journal_id UUID REFERENCES erp_journals(id) ON DELETE RESTRICT,
                reversed_on DATE, reversal_reason VARCHAR(150) NOT NULL DEFAULT '', {$audit})",
            "CREATE TABLE IF NOT EXISTS erp_purchase_payment_bills (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), payment_id UUID NOT NULL REFERENCES erp_purchase_payments(id) ON DELETE CASCADE,
                bill_id UUID NOT NULL REFERENCES erp_purchase_bills(id) ON DELETE RESTRICT, amount NUMERIC(19,4) NOT NULL CHECK (amount > 0), {$audit}, UNIQUE (payment_id, bill_id))",

            "INSERT INTO permissions (name, slug, description, module) VALUES
                ('ERP Purchasing - View', 'erp.purchasing.view', 'See purchase orders, receipts, bills and payments', 'erp-purchasing'),
                ('ERP Purchasing - Orders', 'erp.purchasing.orders', 'Write and confirm purchase orders', 'erp-purchasing'),
                ('ERP Purchasing - Approve', 'erp.purchasing.approve', 'Approve purchase orders that need it', 'erp-purchasing'),
                ('ERP Purchasing - Receive', 'erp.purchasing.receive', 'Receive goods and return them', 'erp-purchasing'),
                ('ERP Purchasing - Bills', 'erp.purchasing.bills', 'Enter, post and reverse supplier bills and credit notes', 'erp-purchasing'),
                ('ERP Purchasing - Pay', 'erp.purchasing.pay', 'Pay supplier bills and reverse payments', 'erp-purchasing')
                ON CONFLICT (slug) DO NOTHING",
            "INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = 'administrator' AND p.module = 'erp-purchasing' ON CONFLICT DO NOTHING",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        foreach (self::SEQUENCES as $code => [$name, $pattern]) {
            Sequence::register($db, $code, $name, $pattern, 'year');
        }
        Roles::grant($db, 'erp-purchasing');
    }

    public function canUninstall(Connection $db): ?string
    {
        $db->query('SELECT EXISTS (SELECT 1 FROM erp_purchase_orders WHERE number IS NOT NULL) OR EXISTS (SELECT 1 FROM erp_purchase_bills WHERE number IS NOT NULL) AS in_use');

        return $db->single()['in_use'] ? 'ERP Purchasing cannot be uninstalled: it holds numbered orders or bills that have to be kept. Disable it instead.' : null;
    }

    public function uninstall(Connection $db): void
    {
        foreach (['payment_bills', 'payments', 'bill_lines', 'bills', 'receipt_lines', 'receipts', 'order_lines', 'orders'] as $table) {
            $db->query("DROP TABLE IF EXISTS erp_purchase_{$table}");
            $db->execute();
        }
        foreach (["DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'erp-purchasing')", "DELETE FROM permissions WHERE module = 'erp-purchasing'"] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        foreach (array_keys(self::SEQUENCES) as $code) {
            Sequence::remove($db, $code);
        }
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $c        = 'App\\Modules\\ErpPurchasing\\Controllers\\Admin\\';
        $orders   = $c . 'OrdersController';
        $receipts = $c . 'ReceiptsController';
        $bills    = $c . 'BillsController';
        $payments = $c . 'PaymentsController';
        $id       = '([a-f0-9\-]{36})';
        $base     = '/admin/erp/purchasing';

        $router->get( $base,                                       $orders, 'index');
        $router->get( "{$base}/orders/form",                       $orders, 'form');
        $router->post("{$base}/orders/store",                      $orders, 'store');
        $router->get( "{$base}/orders/{$id}",                      $orders, 'show');
        $router->get( "{$base}/orders/{$id}/form",                 $orders, 'form');
        $router->post("{$base}/orders/{$id}/update",               $orders, 'store');
        $router->get( "{$base}/orders/{$id}/print",                $orders, 'print');
        $router->post("{$base}/orders/{$id}/(submit|draft|cancel|close|reopen|delete)", $orders, 'change');
        $router->get( "{$base}/orders/{$id}/(receipt|return)",     $receipts, 'form');
        $router->post("{$base}/orders/{$id}/(receipt|return)",     $receipts, 'store');

        $router->get( "{$base}/receipts",                          $receipts, 'index');
        $router->get( "{$base}/receipts/{$id}",                    $receipts, 'show');
        $router->get( "{$base}/receipts/{$id}/reverse",            $receipts, 'reversal');
        $router->post("{$base}/receipts/{$id}/reverse",            $receipts, 'reverse');

        $router->get( "{$base}/bills",                             $bills, 'index');
        $router->get( "{$base}/bills/new/(bill|credit)",           $bills, 'form');
        $router->post("{$base}/bills/new/(bill|credit)",           $bills, 'store');
        $router->get( "{$base}/bills/{$id}",                       $bills, 'show');
        $router->get( "{$base}/bills/{$id}/form",                  $bills, 'editForm');
        $router->post("{$base}/bills/{$id}/update",                $bills, 'update');
        $router->post("{$base}/bills/{$id}/post",                  $bills, 'post');
        $router->post("{$base}/bills/{$id}/delete",                $bills, 'delete');
        $router->get( "{$base}/bills/{$id}/reverse",               $bills, 'reversal');
        $router->post("{$base}/bills/{$id}/reverse",               $bills, 'reverse');
        $router->get( "{$base}/bills/{$id}/pay",                   $payments, 'form');
        $router->post("{$base}/bills/{$id}/pay",                   $payments, 'store');

        $router->get( "{$base}/payments",                          $payments, 'index');
        $router->get( "{$base}/payments/{$id}",                    $payments, 'show');
        $router->get( "{$base}/payments/{$id}/reverse",            $payments, 'reversal');
        $router->post("{$base}/payments/{$id}/reverse",            $payments, 'reverse');
    }
}
