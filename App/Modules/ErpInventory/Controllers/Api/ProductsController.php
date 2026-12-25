<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory\Controllers\Api;

use App\Modules\ErpCore\Controllers\Api\ErpApiController;
use App\Modules\ErpInventory\Products;
use Core\Model;

/** /api/v1/erp/products and /api/v1/erp/stock. Purchase prices, costs and the value of the stock are never sent. */
final class ProductsController extends ErpApiController
{
    public const READ = 'erp.products.read';

    private const COLUMNS = 'id, code, name, type, category_name as category, unit, barcode, description, sales_price, quantity, is_active, updated_at';

    /** Filters: filter, search */
    public function index(): void
    {
        $this->requireScope(self::READ);
        [$page, $perPage] = $this->pageParams();
        $filter = $this->choice('filter', ['active', ...array_filter(array_keys(Products::FILTERS))]) ?: 'active';
        $search = $this->filter('search');
        $db     = (new Model('erp_products'))->db;

        $this->paginated(array_map(self::present(...), Products::list($db, $filter, $search, '', $perPage, ($page - 1) * $perPage)), $page, $perPage, Products::count($db, $filter, $search));
    }

    public function show(string $id): void
    {
        $this->requireScope(self::READ);
        $product = (new Model('erp_products p'))
            ->select('p.*, u.code AS unit, c.name AS category_name, COALESCE(t.quantity, 0) AS quantity')
            ->join('erp_units u', 'u.id = p.unit_id', 'INNER')->join('erp_product_categories c', 'c.id = p.category_id', 'LEFT')->join('erp_stock_totals t', 't.product_id = p.id', 'LEFT')
            ->where('p.id', $id)->whereNull('p.deleted_at')->get(1) ?: $this->fail(404, 'Product not found.');
        $stock = self::stockQuery($id, '')->orderBy('w.code', 'ASC')->get() ?: [];

        $this->respond(self::present($product) + ['stock' => array_map(static fn(array $s): array => self::pick($s, 'warehouse_code, warehouse_name, quantity'), $stock)]);
    }

    /** What is there, per product and warehouse. Filters: product_id, warehouse */
    public function stock(): void
    {
        $this->requireScope(self::READ);
        [$page, $perPage] = $this->pageParams(50, 200);
        $product   = $this->checked('product_id', 'id');
        $warehouse = $this->filter('warehouse', 20);

        $rows = self::stockQuery($product, $warehouse)->orderBy('p.code', 'ASC')->orderBy('w.code', 'ASC')->limitOffset($perPage, ($page - 1) * $perPage)->get() ?: [];
        $this->paginated($rows, $page, $perPage, (int) self::stockQuery($product, $warehouse)->totalRows());
    }

    private static function stockQuery(string $product, string $warehouse): Model
    {
        $query = (new Model('erp_stock_balances b'))
            ->select('p.id AS product_id, p.code AS product_code, p.name AS product_name, w.code AS warehouse_code, w.name AS warehouse_name, b.quantity')
            ->join('erp_products p', 'p.id = b.product_id', 'INNER')->join('erp_warehouses w', 'w.id = b.warehouse_id', 'INNER')->whereNull('p.deleted_at');
        if ($product !== '') {
            $query->where('b.product_id', $product);
        }
        if ($warehouse !== '') {
            $query->where('w.code', $warehouse);
        }

        return $query;
    }

    /** Services have no quantity. */
    private static function present(array $product): array
    {
        return self::pick(['quantity' => $product['type'] === 'stock' ? $product['quantity'] : null] + $product, self::COLUMNS);
    }
}
