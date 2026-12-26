<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Details;
use App\Modules\Catalog\Import;
use App\Modules\Catalog\Products;
use Core\Database\Connection;
use Core\Model;

class ProductsController extends CatalogController
{
    private const PER_PAGE = 30;

    public function index(): void
    {
        $this->requirePermission('catalog.view');
        $db = ($orm = new Model('erp_products'))->db;
        [$filter, $search, $category] = $this->filters();
        $pager = $this->pager(Products::count($db, $filter, $search, $category), self::PER_PAGE);

        $counts = [];
        foreach (array_keys(Products::FILTERS) as $key) {
            $counts[$key] = Products::count($db, $key);
        }

        $this->adminRender('modules/catalog/admin/products', [
            'products'   => Details::withPictures(Products::list($db, $filter, $search, $category, self::PER_PAGE, $pager['offset']), $this->baseUrl, true),
            'categories' => Categories::options($db), 'counts' => $counts, 'filter' => $filter, 'search' => $search, 'category' => $category,
        ] + $pager, 'Products', 'catalog.products');
    }

    /** Choices for a select with data-ajax-url. "single=1" leaves out variants. */
    public function search(): void
    {
        $this->requirePermission('catalog.view');
        $products = Products::list((new Model('erp_products'))->db, $this->query('single') === '1' ? 'single' : 'active', $this->query('q'), '', 20);
        $this->json(array_map(static fn(array $p): array => ['value' => $p['id'], 'label' => "{$p['name']} ({$p['code']})"], $products));
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('catalog.manage');
        $product = $id === '' ? [] : $this->find('erp_products', $id);
        $code    = ['code' => ['label' => 'Code', 'value' => $product['code'] ?? '', 'col' => 'col-md-4', 'attrs' => ['maxlength' => 40, 'placeholder' => 'Given out when empty']]];

        if (isset($product['group_id'])) {
            $fields = ['name' => ['label' => 'Name', 'value' => $product['name'], 'col' => 'col-md-8', 'help' => 'Name, category and brand come from the product it is a variant of.', 'attrs' => ['disabled' => true]]] + $code;
            $fields += GroupsController::optionFields($this->find('catalog_product_groups', $product['group_id']), Details::decode($product['option_values']));
        } else {
            $fields = ['name' => ['label' => 'Name', 'value' => $product['name'] ?? '', 'col' => 'col-md-8', 'attrs' => ['maxlength' => 200, 'required' => true]]] + $code + [
                'category_id' => $this->categoryField($product['category_id'] ?? null, 'Category', 'col-md-6'),
                'brand'       => ['label' => 'Brand', 'value' => $product['brand'] ?? '', 'col' => 'col-md-6', 'attrs' => ['maxlength' => 100]],
            ];
        }
        $this->ask('/admin/catalog/products/' . ($id === '' ? 'store' : "{$id}/update"), $fields + $this->tradeFields($product) + [
            'barcode'     => ['label' => 'Barcode', 'value' => $product['barcode'] ?? '', 'col' => 'col-md-6', 'attrs' => ['maxlength' => 60]],
            'h-details'   => ['label' => 'Details', 'type' => 'heading'],
        ] + $this->imagesField($product) + [
            'description' => ['label' => 'Description', 'type' => 'textarea', 'value' => $product['description'] ?? '', 'attrs' => ['maxlength' => 5000]],
        ] + ['specifications' => $this->specificationsField($product)] + $this->measureFields($product) + [
            'is_active'   => ['label' => 'Active: can be used in new documents and on the site', 'type' => 'check', 'value' => $product['is_active'] ?? true],
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('catalog.manage', $id === '' ? 'catalog.product.create' : 'catalog.product.update', function (Connection $db) use ($id): array {
            $data = ['code' => $this->text('code') === '' ? '' : $this->code('code', 40), 'barcode' => $this->text('barcode', 60), 'is_active' => $this->text('is_active') === '1' ? 1 : 0]
                + $this->postedDetails() + $this->postedTrade();
            $current = $id === '' ? null : Model::on($db, 'erp_products')->select('group_id')->where('id', $id)->get(1);
            if (isset($current['group_id'])) {
                $data['option_values'] = $this->postedOptions(Model::on($db, 'catalog_product_groups')->where('id', $current['group_id'])->get(1));
            } else {
                $data += ['name' => $this->text('name', 200), 'category_id' => $this->text('category_id') ?: null, 'brand' => $this->text('brand', 100)];
            }
            $id   = Products::save($db, $id === '' ? null : $id, $data);
            $name = Model::on($db, 'erp_products')->select('name')->where('id', $id)->get(1)['name'];

            return ['message' => "\"{$name}\" saved.", 'id' => $id, 'details' => ['name' => $name]];
        });
    }

    public function delete(string $id): void
    {
        $this->act('catalog.manage', 'catalog.product.delete', static function (Connection $db) use ($id): array {
            $product = Products::trash($db, $id);

            return ['message' => "\"{$product['name']}\" moved to the trash.", 'id' => $id, 'details' => ['name' => $product['name']]];
        });
    }

    public function importForm(): void
    {
        $this->requirePermission('catalog.manage');
        $this->renderPartial('modules/catalog/admin/_import_form', [
            'columns' => [...Import::COLUMNS, ...array_keys(Import::columns((new Model('erp_products'))->db))], 'maxRows' => Import::MAX_ROWS,
        ]);
    }

    public function import(): void
    {
        set_time_limit(300);
        $this->act('catalog.manage', 'catalog.product.import', function (Connection $db): array {
            $result = Import::run($db, $this->uploadedCsv());

            return ['message' => "{$result['added']} products added, {$result['updated']} changed.", 'details' => $result];
        });
    }

    public function export(): void
    {
        $this->requirePermission('catalog.view');
        set_time_limit(300);
        Auth::audit('catalog.product.export', $this->module);
        $rows   = Import::export((new Model('erp_products'))->db, ...$this->filters());
        $header = $rows->current();
        $rows->next();
        $this->csv('products-' . date('Ymd'), $header, new \NoRewindIterator($rows));
    }

    /** @return array{0: string, 1: string, 2: string} Filter, search and category of the list */
    private function filters(): array
    {
        return [isset(Products::FILTERS[$this->query('filter')]) ? $this->query('filter') : '', $this->query('search'), $this->query('category')];
    }
}
