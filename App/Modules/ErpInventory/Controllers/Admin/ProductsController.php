<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory\Controllers\Admin;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Reports;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpInventory\Products;
use App\Modules\ErpInventory\Stock;
use Core\Model;

class ProductsController extends ErpController
{
    protected string $module = 'erp-inventory';

    private const PER_PAGE = 30;

    public function index(): void
    {
        $this->requirePermission('erp.inventory.view');
        $db       = ($orm = new Model('erp_products'))->db;
        $filter   = isset(Products::FILTERS[$this->query('filter')]) ? $this->query('filter') : '';
        $search   = $this->query('search');
        $category = $this->query('category');
        $total    = Products::count($db, $filter, $search, $category);
        $pages    = max(1, (int) ceil($total / self::PER_PAGE));
        $page     = min($pages, max(1, (int) $this->query('page')));

        $counts = [];
        foreach (array_keys(Products::FILTERS) as $key) {
            $counts[$key] = Products::count($db, (string) $key);
        }

        $this->adminRender('modules/erp-inventory/admin/products', [
            'products'   => Products::list($db, $filter, $search, $category, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'categories' => $this->db('erp_product_categories')->select('id, name')->orderBy('name', 'ASC')->get() ?: [], 'counts' => $counts,
            'filter' => $filter, 'search' => $search, 'category' => $category, 'total' => $total, 'page' => $page, 'pages' => $pages,
        ], 'Products', 'erp-inventory.dashboard');
    }

    /** Choices for a select with data-ajax-url. "type" can be "stock" or "service". */
    public function search(): void
    {
        $this->requirePermission('erp.inventory.view');
        $products = Products::list((new Model('erp_products'))->db, in_array($this->query('type'), ['stock', 'service'], true) ? $this->query('type') : 'active', $this->query('q'), '', 20);
        $this->json(array_map(static fn(array $p): array => ['value' => $p['id'], 'label' => "{$p['name']} ({$p['code']})"], $products));
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.inventory.view');
        $orm     = new Model('erp_products');
        $product = $orm->select('erp_products.*, erp_units.code AS unit, erp_product_categories.name AS category_name')
            ->join('erp_units', 'erp_units.id = erp_products.unit_id', 'INNER')
            ->join('erp_product_categories', 'erp_product_categories.id = erp_products.category_id', 'LEFT')
            ->where('erp_products.id', $id)->whereNull('erp_products.deleted_at')->get(1);
        if (!$product) {
            $this->flash('error', 'This product no longer exists.');
            $this->redirect($this->baseUrl . '/admin/erp/inventory');
        }
        $total = (int) $this->db('erp_stock_moves')->where('product_id', $id)->totalRows();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page  = min($pages, max(1, (int) $this->query('page')));

        $this->adminRender('modules/erp-inventory/admin/product', [
            'product'  => $product,
            'stock'    => $this->db('erp_stock_totals')->where('product_id', $id)->get(1) ?: ['quantity' => '0', 'value' => '0', 'average_cost' => '0'],
            'balances' => $this->db('erp_stock_balances')->select('erp_warehouses.name, erp_stock_balances.quantity')
                ->join('erp_warehouses', 'erp_warehouses.id = erp_stock_balances.warehouse_id', 'INNER')
                ->where('erp_stock_balances.product_id', $id)->where('erp_stock_balances.quantity', 0, '>')->orderBy('erp_warehouses.code', 'ASC')->get() ?: [],
            'moves'    => $this->db('erp_stock_moves')->select('erp_stock_moves.*, erp_warehouses.name AS warehouse_name')
                ->join('erp_warehouses', 'erp_warehouses.id = erp_stock_moves.warehouse_id', 'INNER')
                ->where('erp_stock_moves.product_id', $id)->orderBy('erp_stock_moves.move_no', 'DESC')->limitOffset(self::PER_PAGE, ($page - 1) * self::PER_PAGE)->get() ?: [],
            'taxes'    => array_column($this->db('erp_taxes')->select('id, name')->get() ?: [], 'name', 'id'),
            'total' => $total, 'page' => $page, 'pages' => $pages,
        ], $product['name'], 'erp-inventory.dashboard');
    }

    /** The units moved to the catalogue; old links and bookmarks still work. */
    public function units(): void
    {
        $this->redirect($this->baseUrl . '/admin/catalog/units');
    }

    /** What is in stock on a day and what it is worth, next to the inventory account. */
    public function value(): void
    {
        $this->requirePermission('erp.inventory.view');
        $date = $this->query('date');
        try {
            Period::checkDate($date);
        } catch (\DomainException) {
            $date = date('Y-m-d');
        }
        $db   = (new Model('erp_stock_moves'))->db;
        $rows = Stock::asOf($db, $date);
        if ($this->query('export') === 'csv') {
            $this->csv("stock-value-{$date}", ['Code', 'Product', 'Unit', 'Quantity', 'Value'], array_map(static fn(array $r): array => [$r['code'], $r['name'], $r['unit'], $r['quantity'], $r['value']], $rows));
        }
        $account = Accounts::roles($db)['inventory'] ?? null;

        $this->adminRender('modules/erp-inventory/admin/value', [
            'rows' => $rows, 'date' => $date, 'total' => Money::add('0', ...array_column($rows, 'value')), 'company' => Company::current(),
            'booked' => $account === null ? null : (Reports::balances($db, null, $date)[$account] ?? '0'),
        ], 'Stock Value', 'erp-inventory.value');
    }
}
