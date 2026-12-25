<?php

declare(strict_types=1);

namespace App\Modules\ErpSales\Controllers\Api;

use App\Modules\ErpCore\Controllers\Api\ErpApiController;
use App\Modules\ErpSales\Orders;
use Core\Database\Connection;
use Core\Model;

/** /api/v1/erp/sales-orders. A key can write drafts; quoting and confirming stays with people. */
final class OrdersController extends ErpApiController
{
    public const READ  = 'erp.sales.read';
    public const WRITE = 'erp.sales.write';
    public const LINE  = 'position, product_id, product_code, description, quantity, unit, unit_price, discount, tax_code, net';

    private const COLUMNS = 'id, number, quote_number, status, customer_id, customer, order_date, valid_until, expected_on, warehouse, reference, net, tax, total, created_at, updated_at';

    /** Filters: status, customer_id, reference, changed_since */
    public function index(): void
    {
        $this->requireScope(self::READ);
        [$page, $perPage] = $this->pageParams();
        $filters = [
            'o.status = :status' => $this->choice('status', array_keys(Orders::STATUSES)), 'o.customer_id = :customer' => $this->checked('customer_id', 'id'),
            'o.reference = :reference' => $this->filter('reference'), 'o.updated_at >= :since' => $this->checked('changed_since', 'date'),
        ];
        $query = static function () use ($filters): Model {
            $query = self::query();
            foreach (array_filter($filters, static fn(string $value): bool => $value !== '') as $condition => $value) {
                $query->whereRaw($condition, [strrchr($condition, ':') => $value]);
            }

            return $query;
        };

        $rows = $query()->orderBy('o.created_at', 'DESC')->orderBy('o.id', 'ASC')->limitOffset($perPage, ($page - 1) * $perPage)->get() ?: [];
        $this->paginated(array_map(static fn(array $o): array => self::pick($o, self::COLUMNS), $rows), $page, $perPage, (int) $query()->totalRows());
    }

    public function show(string $id): void
    {
        $this->requireScope(self::READ);
        $this->respond($this->order($id));
    }

    public function store(): void
    {
        $fields = ['customer', 'order_date', 'valid_until', 'expected_on', 'warehouse', 'reference', 'note', 'lines'];
        $id     = $this->write(self::WRITE, 'erp.sales.draft', 'erp-sales', $fields, static function (Connection $db, array $body): string {
            $lines = $body['lines'] ?? null;
            if (!is_array($lines) || !array_is_list($lines)) {
                throw new \DomainException('"lines" has to be a list.');
            }

            return Orders::saveDraft($db, null, [
                'customer_id' => self::resolve($db, 'erp_contacts', self::text($body, 'customer'), 'customer'),
                'order_date'  => self::text($body, 'order_date') ?: date('Y-m-d'), 'valid_until' => self::text($body, 'valid_until'), 'expected_on' => self::text($body, 'expected_on'),
                'warehouse_id' => self::warehouse($db, self::text($body, 'warehouse')), 'reference' => self::text($body, 'reference', 100), 'note' => self::text($body, 'note', 1000),
            ], array_map(static fn(int $i, mixed $line): array => self::line($db, $i, $line), array_keys($lines), $lines));
        });
        $this->respond($this->order($id), null, 201);
    }

    /** One line of the body, as DocumentLines::resolve() takes it. */
    private static function line(Connection $db, int $i, mixed $line): array
    {
        try {
            if (!is_array($line)) {
                throw new \DomainException('it has to be an object.');
            }
            self::onlyKnown($line, ['product', 'description', 'quantity', 'unit_price', 'discount', 'tax']);
            $product = self::text($line, 'product');
            $tax     = self::text($line, 'tax');

            return [
                'product_id' => $product === '' ? '' : self::resolve($db, 'erp_products', $product, 'product'), 'description' => self::text($line, 'description'),
                'quantity' => self::number($line, 'quantity'), 'unit_price' => self::number($line, 'unit_price'), 'discount' => self::number($line, 'discount'),
                'tax_id' => $tax === '' || $tax === 'none' ? $tax : self::resolve($db, 'erp_taxes', $tax, 'tax'),
            ];
        } catch (\DomainException $e) {
            throw new \DomainException('Line ' . ($i + 1) . ': ' . $e->getMessage());
        }
    }

    /** Can be left out when there is only one. */
    private static function warehouse(Connection $db, string $idOrCode): string
    {
        if ($idOrCode !== '') {
            return self::resolve($db, 'erp_warehouses', $idOrCode, 'warehouse');
        }
        $all = Model::on($db, 'erp_warehouses')->select('id')->where('is_active', 1)->whereNull('deleted_at')->get() ?: [];

        return count($all) === 1 ? $all[0]['id'] : throw new \DomainException('Name the "warehouse".');
    }

    private static function query(): Model
    {
        return (new Model('erp_sales_orders o'))->select('o.*, c.name AS customer, w.code AS warehouse')
            ->join('erp_contacts c', 'c.id = o.customer_id', 'INNER')->join('erp_warehouses w', 'w.id = o.warehouse_id', 'INNER');
    }

    private function order(string $id): array
    {
        $order = self::query()->where('o.id', $id)->get(1) ?: $this->fail(404, 'Sales order not found.');
        $lines = (new Model('erp_sales_order_lines l'))
            ->select('l.*, p.code AS product_code, u.code AS unit, t.code AS tax_code')
            ->join('erp_products p', 'p.id = l.product_id', 'LEFT')->join('erp_units u', 'u.id = p.unit_id', 'LEFT')->join('erp_taxes t', 't.id = l.tax_id', 'LEFT')
            ->where('l.order_id', $id)->orderBy('l.position', 'ASC')->get() ?: [];

        return self::pick($order, self::COLUMNS) + ['note' => $order['note'], 'taxes' => json_decode($order['taxes'], true),
            'lines' => array_map(static fn(array $l): array => self::pick($l, self::LINE . ', delivered_quantity, invoiced_quantity'), $lines)];
    }
}
