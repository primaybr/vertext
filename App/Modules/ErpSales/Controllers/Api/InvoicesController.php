<?php

declare(strict_types=1);

namespace App\Modules\ErpSales\Controllers\Api;

use App\Modules\ErpCore\Controllers\Api\ErpApiController;
use App\Modules\ErpSales\Invoices;
use Core\Model;

/** /api/v1/erp/invoices: posted invoices and credit notes, and reversed ones. Drafts are not shown. */
final class InvoicesController extends ErpApiController
{
    private const COLUMNS = 'id, number, kind, status, customer_id, customer_name, order_id, invoice_date, due_on, reference, net, tax, rounding, total, open, reversed_on, updated_at';

    /** Filters: kind, status, customer_id, from, to, unpaid, changed_since */
    public function index(): void
    {
        $this->requireScope(OrdersController::READ);
        [$page, $perPage] = $this->pageParams();
        $where = "i.status <> 'draft'";
        $binds = [];
        foreach ([
            'kind' => ['i.kind = :kind', $this->choice('kind', ['invoice', 'credit'])], 'status' => ['i.status = :status', $this->choice('status', ['posted', 'reversed'])],
            'customer' => ['i.customer_id = :customer', $this->checked('customer_id', 'id')], 'from' => ['i.invoice_date >= :from', $this->checked('from', 'date')],
            'to' => ['i.invoice_date <= :to', $this->checked('to', 'date')], 'since' => ['i.updated_at >= :since', $this->checked('changed_since', 'date')],
        ] as $name => [$condition, $value]) {
            if ($value !== '') {
                $where           .= " AND {$condition}";
                $binds[":{$name}"] = $value;
            }
        }
        if ($this->choice('unpaid', ['1']) === '1') {
            $where .= ' AND ' . Invoices::OPEN . ' > 0';
        }

        $db = (new Model('erp_sales_invoices'))->db;
        $db->query("SELECT COUNT(*) AS n FROM erp_sales_invoices i WHERE {$where}");
        $db->arrayBind($binds);
        $total = (int) $db->single()['n'];
        $db->query('SELECT i.*, ' . Invoices::OPEN . " AS open FROM erp_sales_invoices i WHERE {$where} ORDER BY i.invoice_date DESC, i.number DESC LIMIT {$perPage} OFFSET " . ($page - 1) * $perPage);
        $db->arrayBind($binds);

        $this->paginated(array_map(static fn(array $i): array => self::pick($i, self::COLUMNS), $db->resultSet() ?: []), $page, $perPage, $total);
    }

    public function show(string $id): void
    {
        $this->requireScope(OrdersController::READ);
        $db = (new Model('erp_sales_invoices'))->db;
        $db->query('SELECT i.*, ' . Invoices::OPEN . " AS open FROM erp_sales_invoices i WHERE i.id = :id AND i.status <> 'draft'");
        $db->arrayBind([':id' => $id]);
        $invoice = $db->single() ?: $this->fail(404, 'Invoice not found.');
        $lines   = (new Model('erp_sales_invoice_lines l'))
            ->select('l.*, p.code AS product_code, u.code AS unit, t.code AS tax_code')
            ->join('erp_products p', 'p.id = l.product_id', 'LEFT')->join('erp_units u', 'u.id = p.unit_id', 'LEFT')->join('erp_taxes t', 't.id = l.tax_id', 'LEFT')
            ->where('l.invoice_id', $id)->orderBy('l.position', 'ASC')->get() ?: [];

        $this->respond(self::pick($invoice, self::COLUMNS) + self::pick($invoice, 'customer_address, customer_tax_number, note') + [
            'taxes' => json_decode($invoice['taxes'], true),
            'lines' => array_map(static fn(array $l): array => self::pick($l, OrdersController::LINE), $lines),
        ]);
    }
}
