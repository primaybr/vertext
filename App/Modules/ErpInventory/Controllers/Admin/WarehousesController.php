<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory\Controllers\Admin;

use App\Modules\ErpCore\Controllers\Admin\ErpController;
use Core\Database\Connection;
use Core\Model;

class WarehousesController extends ErpController
{
    protected string $module = 'erp-inventory';

    /** Warehouses, and the product categories next to them. */
    public function index(): void
    {
        $this->requirePermission('erp.inventory.view');
        $this->adminRender('modules/erp-inventory/admin/warehouses', [
            'warehouses' => $this->db('erp_warehouses')->select('erp_warehouses.*, (SELECT COUNT(*) FROM erp_stock_balances b WHERE b.warehouse_id = erp_warehouses.id AND b.quantity > 0) AS products')->orderBy('code', 'ASC')->get() ?: [],
            'categories' => $this->db('erp_product_categories')->select('erp_product_categories.*, (SELECT COUNT(*) FROM erp_products p WHERE p.category_id = erp_product_categories.id AND p.deleted_at IS NULL) AS products')->orderBy('name', 'ASC')->get() ?: [],
        ], 'Warehouses', 'erp-inventory.warehouses');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('erp.inventory.warehouses');
        $this->renderPartial('modules/erp-inventory/admin/_warehouse_form', [
            'warehouse' => $id === '' ? null : $this->find('erp_warehouses', $id),
            'action'    => $this->baseUrl . '/admin/erp/inventory/warehouses/' . ($id === '' ? 'store' : "{$id}/update"),
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('erp.inventory.warehouses', $id === '' ? 'erp.warehouse.create' : 'erp.warehouse.update', function (Connection $db) use ($id): array {
            $data = ['code' => $this->code('code'), 'name' => $this->text('name', 100), 'address' => $this->text('address'), 'is_active' => $this->text('is_active') === '1' ? 1 : 0];
            if ($data['name'] === '') {
                throw new \DomainException('The name is required.');
            }
            if ($id === '') {
                $id = (string) Model::on($db, 'erp_warehouses')->save($data);
            } else {
                if (!$data['is_active'] && Model::on($db, 'erp_stock_balances')->withoutTimestamps()->where('warehouse_id', $id)->where('quantity', 0, '>')->get(1)) {
                    throw new \DomainException('There is still stock in this warehouse. Transfer it first.');
                }
                if (Model::on($db, 'erp_warehouses')->where('id', $id)->update($data) !== 1) {
                    throw new \DomainException('This warehouse no longer exists.');
                }
            }

            return ['message' => "Warehouse \"{$data['name']}\" saved.", 'id' => $id, 'details' => $data];
        });
    }

    public function delete(string $id): void
    {
        $this->act('erp.inventory.warehouses', 'erp.warehouse.delete', static function (Connection $db) use ($id): array {
            foreach (['erp_stock_moves' => ['warehouse_id'], 'erp_stock_documents' => ['warehouse_id', 'to_warehouse_id']] as $table => $columns) {
                foreach ($columns as $column) {
                    if (Model::on($db, $table)->select('id')->where($column, $id)->get(1)) {
                        throw new \DomainException('This warehouse has been used and has to be kept. Deactivate it instead.');
                    }
                }
            }
            Model::on($db, 'erp_warehouses')->where('id', $id)->delete();

            return ['message' => 'Warehouse deleted.', 'id' => $id];
        });
    }
}
