<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Admin;

use App\CMS\Publication;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Details;
use Core\Database\Connection;
use Core\Model;

class CategoriesController extends CatalogController
{
    public function index(): void
    {
        $this->requirePermission('catalog.view');
        $orm  = new Model('erp_product_categories');
        $tree = array_map(self::withImages(...), Categories::tree($orm->db));
        $this->adminRender('modules/catalog/admin/categories', ['categories' => Details::withPictures($tree, $this->baseUrl, true)], 'Categories', 'catalog.categories');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('catalog.manage');
        $category = $id === '' ? [] : $this->find('erp_product_categories', $id);
        $this->ask('/admin/catalog/categories/' . ($id === '' ? 'store' : "{$id}/update"), [
            'name'      => ['label' => 'Name', 'value' => $category['name'] ?? '', 'attrs' => ['maxlength' => 100, 'required' => true]],
            'parent_id' => $this->categoryField($category['parent_id'] ?? null, 'Inside', 'col-md-8'),
            'position'  => ['label' => 'Order', 'type' => 'number', 'value' => (int) ($category['position'] ?? 0), 'col' => 'col-md-4', 'help' => 'Lower comes first.', 'attrs' => ['min' => 0, 'max' => 9999]],
            'slug'      => ['label' => 'Name in the address', 'value' => $category['slug'] ?? '', 'attrs' => ['maxlength' => 100, 'placeholder' => 'Made from the name when empty']],
        ] + $this->imagesField(self::withImages($category + ['image_id' => null]), 'Image', 1, ''));
    }

    public function store(string $id = ''): void
    {
        $this->act('catalog.manage', $id === '' ? 'catalog.category.create' : 'catalog.category.update', function (Connection $db) use ($id): array {
            $name   = $this->text('name', 100);
            $images = $this->list('images');
            $id     = Categories::save($db, $id === '' ? null : $id, [
                'name' => $name, 'parent_id' => $this->text('parent_id') ?: null, 'position' => (int) $this->text('position'), 'slug' => $this->text('slug', 100),
            ] + ($images === null ? [] : ['image_id' => array_values(array_filter($images))[0] ?? null]));

            return ['message' => "Category \"{$name}\" saved.", 'id' => $id, 'details' => ['name' => $name], 'after' => static fn() => Publication::changed('erp_product_categories', [$id])];
        });
    }

    public function delete(string $id): void
    {
        $this->act('catalog.manage', 'catalog.category.delete', static function (Connection $db) use ($id): array {
            Categories::delete($db, $id);

            return ['message' => 'Category deleted.', 'id' => $id, 'after' => static fn() => Publication::changed('erp_product_categories', [$id])];
        });
    }

    /** A category has one image; what shows images takes a list. */
    private static function withImages(array $category): array
    {
        return $category + ['images' => Details::json(array_filter([$category['image_id']]))];
    }
}
