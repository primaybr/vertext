<?php

declare(strict_types=1);

namespace App\Modules\Shop\Controllers\Admin;

use App\CMS\Money;
use App\Modules\Catalog\Details;
use App\Modules\Shop\Collections;
use Core\Database\Connection;

class CollectionsController extends ShopController
{
    public function index(): void
    {
        $this->requirePermission('shop.view');
        $rows = array_map(self::withImages(...), Collections::list($this->connection()));
        $this->adminRender('modules/shop/admin/collections', ['collections' => Details::withPictures($rows, $this->baseUrl, true)], 'Collections', 'shop.collections');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('shop.listings');
        $row   = $id === '' ? [] : $this->find('shop_collections', $id);
        $rules = Details::decode($row['rules'] ?? null);
        $price = static fn(string $limit): array => ['value' => isset($rules[$limit]) ? Money::plain($rules[$limit]) : '', 'col' => 'col-md-6', 'attrs' => ['inputmode' => 'decimal']];
        $this->ask('/admin/shop/collections/' . ($id === '' ? 'store' : "{$id}/update"), [
            'name'         => ['label' => 'Name', 'value' => $row['name'] ?? '', 'col' => 'col-md-8', 'attrs' => ['maxlength' => 100, 'required' => true]],
            'position'     => ['label' => 'Order', 'type' => 'number', 'value' => (int) ($row['position'] ?? 0), 'col' => 'col-md-4', 'help' => 'Lower comes first.', 'attrs' => ['min' => 0, 'max' => 9999]],
            'slug'         => ['label' => 'Name in the address', 'value' => $row['slug'] ?? '', 'attrs' => ['maxlength' => 100, 'placeholder' => 'Made from the name when empty']],
            'description'  => ['label' => 'Description', 'type' => 'textarea', 'rows' => 2, 'value' => $row['description'] ?? '', 'attrs' => ['maxlength' => 2000]],
        ] + $this->imagesField(self::withImages($row + ['image_id' => null]), 'Image', 1, '') + [
            'is_published' => ['label' => 'Show in the shop', 'type' => 'check', 'value' => $row['is_published'] ?? true],
            'h-products'   => ['label' => 'Products', 'type' => 'heading'],
            'kind'         => ['label' => 'Which products', 'type' => 'select', 'options' => ['picked' => 'Picked by hand', 'rules' => 'All that meet the conditions below'], 'value' => $rules === [] ? 'picked' : 'rules'],
            'category_id'  => ['help' => 'Includes the categories inside it.'] + $this->categoryField($rules['category_id'] ?? null, 'Category', 'col-md-6'),
            'brands'       => ['label' => 'Brands', 'value' => implode(', ', $rules['brands'] ?? []), 'col' => 'col-md-6', 'help' => 'Separated by commas.', 'attrs' => ['maxlength' => 255]],
            'min'          => ['label' => 'Price from'] + $price('min'),
            'max'          => ['label' => 'Price up to'] + $price('max'),
            'sale'         => ['label' => 'Only products on sale', 'type' => 'check', 'value' => $rules['sale'] ?? false],
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('shop.listings', $id === '' ? 'shop.collection.create' : 'shop.collection.update', function (Connection $db) use ($id): array {
            $name   = $this->text('name', 100);
            $images = $this->list('images');
            $saved  = Collections::save($db, $id === '' ? null : $id, [
                'name' => $name, 'slug' => $this->text('slug', 100), 'description' => $this->text('description', 2000), 'position' => (int) $this->text('position'), 'is_published' => $this->text('is_published') === '1',
                'rules' => $this->text('kind') !== 'rules' ? null : [
                    'category_id' => $this->text('category_id'), 'brands' => array_values(array_filter(array_map(trim(...), explode(',', $this->text('brands'))), static fn(string $brand): bool => $brand !== '')),
                    'min' => self::amount($this->text('min')), 'max' => self::amount($this->text('max')), 'sale' => $this->text('sale') === '1',
                ],
            ] + ($images === null ? [] : ['image_id' => array_values(array_filter($images))[0] ?? null]));

            return ['message' => "Collection \"{$name}\" saved.", 'id' => $saved, 'details' => ['name' => $name]];
        });
    }

    public function productsForm(string $id): void
    {
        $this->requirePermission('shop.listings');
        $this->renderPartial('modules/shop/admin/_collection_products', ['collection' => $this->find('shop_collections', $id), 'products' => Collections::picked($this->connection(), $id)]);
    }

    public function products(string $id): void
    {
        $this->act('shop.listings', 'shop.collection.products', function (Connection $db) use ($id): array {
            $products = array_values(array_filter(array_column($this->rows(['item_id']), 'item_id')));
            Collections::pick($db, $id, $products);

            return ['message' => 'Products of the collection saved.', 'id' => $id, 'details' => ['products' => count($products)]];
        });
    }

    public function delete(string $id): void
    {
        $this->act('shop.listings', 'shop.collection.delete', static function (Connection $db) use ($id): array {
            $collection = Collections::trash($db, $id);

            return ['message' => "\"{$collection['name']}\" moved to the trash.", 'id' => $id, 'details' => ['name' => $collection['name']]];
        });
    }

    /** A collection has one image; what shows images takes a list. */
    private static function withImages(array $row): array
    {
        return $row + ['images' => Details::json(array_filter([$row['image_id']]))];
    }
}
