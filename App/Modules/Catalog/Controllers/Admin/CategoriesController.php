<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Admin;

use App\Controllers\Admin\CrudController;
use Core\Database\Connection;
use Core\Model;

class CategoriesController extends CrudController
{
    protected string $module = 'catalog';

    public function index(): void
    {
        $this->requirePermission('catalog.view');
        $this->adminRender('modules/catalog/admin/categories', [
            'categories' => $this->db('erp_product_categories')->select('erp_product_categories.*, (SELECT COUNT(*) FROM erp_products p WHERE p.category_id = erp_product_categories.id AND p.deleted_at IS NULL) AS products')->orderBy('name', 'ASC')->get() ?: [],
        ], 'Categories', 'catalog.categories');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('catalog.manage');
        $category = $id === '' ? [] : $this->find('erp_product_categories', $id);
        $this->ask('/admin/catalog/categories/' . ($id === '' ? 'store' : "{$id}/update"), [
            'name' => ['label' => 'Name', 'value' => $category['name'] ?? '', 'attrs' => ['maxlength' => 100, 'required' => true]],
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('catalog.manage', $id === '' ? 'catalog.category.create' : 'catalog.category.update', function (Connection $db) use ($id): array {
            $name = $this->text('name', 100);
            if ($name === '') {
                throw new \DomainException('The name is required.');
            }
            $twin = Model::on($db, 'erp_product_categories')->where('name', $name)->get(1);
            if ($twin && $twin['id'] !== $id) {
                throw new \DomainException('There is already a category with this name.');
            }
            if ($id === '') {
                $id = (string) Model::on($db, 'erp_product_categories')->save(['name' => $name]);
            } elseif (Model::on($db, 'erp_product_categories')->where('id', $id)->update(['name' => $name]) !== 1) {
                throw new \DomainException('This category no longer exists.');
            }

            return ['message' => "Category \"{$name}\" saved.", 'id' => $id, 'details' => ['name' => $name]];
        });
    }

    public function delete(string $id): void
    {
        $this->act('catalog.manage', 'catalog.category.delete', static function (Connection $db) use ($id): array {
            if (Model::on($db, 'erp_products')->select('id')->where('category_id', $id)->get(1)) {
                throw new \DomainException('There are products in this category, or in the trash. Move them to another one first.');
            }
            Model::on($db, 'erp_product_categories')->where('id', $id)->delete();

            return ['message' => 'Category deleted.', 'id' => $id];
        });
    }
}
