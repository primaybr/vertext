<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory\Controllers\Admin;

use App\Modules\ErpCore\Controllers\Admin\ErpController;
use Core\Database\Connection;
use Core\Model;

/** Product categories, listed on the warehouses page. */
class CategoriesController extends ErpController
{
    protected string $module = 'erp-inventory';

    public function form(string $id = ''): void
    {
        $this->requirePermission('erp.inventory.products');
        $this->renderPartial('modules/erp-inventory/admin/_category_form', [
            'category' => $id === '' ? null : $this->find('erp_product_categories', $id),
            'action'   => $this->baseUrl . '/admin/erp/inventory/categories/' . ($id === '' ? 'store' : "{$id}/update"),
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('erp.inventory.products', $id === '' ? 'erp.category.create' : 'erp.category.update', function (Connection $db) use ($id): array {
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
        $this->act('erp.inventory.products', 'erp.category.delete', static function (Connection $db) use ($id): array {
            if (Model::on($db, 'erp_products')->select('id')->where('category_id', $id)->get(1)) {
                throw new \DomainException('There are products in this category, or in the trash. Move them to another one first.');
            }
            Model::on($db, 'erp_product_categories')->where('id', $id)->delete();

            return ['message' => 'Category deleted.', 'id' => $id];
        });
    }
}
