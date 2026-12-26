<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Admin;

use App\CMS\Money;
use App\Controllers\Admin\CrudController;
use App\Modules\Catalog\Products;
use Core\Database\Connection;
use Core\Model;

class ProductsController extends CrudController
{
    protected string $module = 'catalog';

    private const PER_PAGE = 30;

    public function index(): void
    {
        $this->requirePermission('catalog.view');
        $db       = ($orm = new Model('erp_products'))->db;
        $filter   = isset(Products::FILTERS[$this->query('filter')]) ? $this->query('filter') : '';
        $search   = $this->query('search');
        $category = $this->query('category');
        $pager    = $this->pager(Products::count($db, $filter, $search, $category), self::PER_PAGE);

        $counts = [];
        foreach (array_keys(Products::FILTERS) as $key) {
            $counts[$key] = Products::count($db, $key);
        }

        $this->adminRender('modules/catalog/admin/products', [
            'products'   => Products::list($db, $filter, $search, $category, self::PER_PAGE, $pager['offset']),
            'categories' => $this->categories(), 'counts' => $counts, 'filter' => $filter, 'search' => $search, 'category' => $category,
        ] + $pager, 'Products', 'catalog.products');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('catalog.manage');
        $product = $id === '' ? [] : $this->find('erp_products', $id);
        $units   = [];
        foreach ($this->db('erp_units')->orderBy('name', 'ASC')->get() ?: [] as $unit) {
            if ($unit['deleted_at'] === null || $unit['id'] === ($product['unit_id'] ?? null)) {
                $units[$unit['id']] = "{$unit['name']} ({$unit['code']})";
            }
        }
        $types = ['stock' => 'Goods', 'service' => 'Service'];
        $fixed = static fn(string $label, string $value): array => ['label' => $label, 'value' => $value, 'col' => 'col-md-4', 'help' => 'Fixed because there are stock movements.', 'attrs' => ['disabled' => true]];
        $price = $product['sales_price'] ?? '0';

        $fields = [
            'name' => ['label' => 'Name', 'value' => $product['name'] ?? '', 'col' => 'col-md-8', 'attrs' => ['maxlength' => 200, 'required' => true]],
            'code' => ['label' => 'Code', 'value' => $product['code'] ?? '', 'col' => 'col-md-4', 'attrs' => ['maxlength' => 40, 'placeholder' => 'Given out when empty']],
        ] + ($product['has_history'] ?? false ? [
            'type'    => $fixed('Type', $types[$product['type']]),
            'unit_id' => $fixed('Unit', $units[$product['unit_id']]),
        ] : [
            'type'    => ['label' => 'Type', 'type' => 'select', 'options' => $types, 'value' => $product['type'] ?? 'stock', 'col' => 'col-md-4'],
            'unit_id' => ['label' => 'Unit', 'type' => 'select', 'options' => $units, 'searchable' => true, 'value' => $product['unit_id'] ?? '', 'col' => 'col-md-4'],
        ]) + [
            'category_id' => ['label' => 'Category', 'type' => 'select', 'options' => ['' => '- None -'] + array_column($this->categories(), 'name', 'id'), 'searchable' => true, 'value' => $product['category_id'] ?? '', 'col' => 'col-md-4'],
            'sales_price' => ['label' => 'Sales price', 'value' => Money::isZero($price) ? '' : Money::plain($price), 'col' => 'col-md-6', 'attrs' => ['inputmode' => 'decimal']],
        ];
        foreach (Products::handlers('fields') as $more) {
            $fields += $more($product);
        }
        $this->ask('/admin/catalog/products/' . ($id === '' ? 'store' : "{$id}/update"), $fields + [
            'barcode'     => ['label' => 'Barcode', 'value' => $product['barcode'] ?? '', 'col' => 'col-md-6', 'attrs' => ['maxlength' => 60]],
            'description' => ['label' => 'Description', 'type' => 'textarea', 'value' => $product['description'] ?? '', 'attrs' => ['maxlength' => 5000]],
            'is_active'   => ['label' => 'Active: can be used in new documents and on the site', 'type' => 'check', 'value' => $product['is_active'] ?? true],
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('catalog.manage', $id === '' ? 'catalog.product.create' : 'catalog.product.update', function (Connection $db) use ($id): array {
            $data = [
                'code' => $this->text('code') === '' ? '' : $this->code('code', 40), 'name' => $this->text('name', 200), 'category_id' => $this->text('category_id') ?: null,
                'barcode' => $this->text('barcode', 60), 'description' => $this->text('description', 5000), 'is_active' => $this->text('is_active') === '1' ? 1 : 0,
                'sales_price' => $this->text('sales_price') === '' ? '0' : Money::parse($this->text('sales_price')),
            ];
            foreach (['type', 'unit_id'] as $field) {
                if ($this->text($field) !== '') { // not posted once they are fixed
                    $data[$field] = $this->text($field);
                }
            }
            foreach (Products::handlers('input') as $input) {
                $data += $input($this->text(...));
            }
            $id = Products::save($db, $id === '' ? null : $id, $data);

            return ['message' => "\"{$data['name']}\" saved.", 'id' => $id, 'details' => ['name' => $data['name']]];
        });
    }

    public function delete(string $id): void
    {
        $this->act('catalog.manage', 'catalog.product.delete', static function (Connection $db) use ($id): array {
            $product = Products::trash($db, $id);

            return ['message' => "\"{$product['name']}\" moved to the trash.", 'id' => $id, 'details' => ['name' => $product['name']]];
        });
    }

    private function categories(): array
    {
        return $this->db('erp_product_categories')->select('id, name')->orderBy('name', 'ASC')->get() ?: [];
    }
}
