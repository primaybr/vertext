<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Admin;

use App\CMS\Auth;
use App\Controllers\Admin\CrudController;
use Core\Database\Connection;
use Core\Model;

class UnitsController extends CrudController
{
    protected string $module = 'catalog';

    public function index(): void
    {
        $this->requirePermission('catalog.view');
        $this->adminRender('modules/catalog/admin/units', [
            'units' => $this->db('erp_units')->whereNull('deleted_at')->orderBy('code', 'ASC')->get() ?: [],
        ], 'Units', 'catalog.units');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('catalog.manage');
        $unit = $id === '' ? [] : $this->find('erp_units', $id);
        $this->ask('/admin/catalog/units/' . ($id === '' ? 'store' : "{$id}/update"), [
            'code'     => ['label' => 'Code', 'value' => $unit['code'] ?? '', 'col' => 'col-md-6', 'attrs' => ['maxlength' => 20, 'required' => true]],
            'decimals' => ['label' => 'Decimals in quantities', 'type' => 'number', 'value' => (int) ($unit['decimals'] ?? 0), 'col' => 'col-md-6', 'attrs' => ['min' => 0, 'max' => 4, 'required' => true]],
            'name'     => ['label' => 'Name', 'value' => $unit['name'] ?? '', 'attrs' => ['maxlength' => 100, 'required' => true]],
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('catalog.manage', $id === '' ? 'catalog.unit.create' : 'catalog.unit.update', function (Connection $db) use ($id): array {
            $data = ['code' => $this->code('code'), 'name' => $this->text('name', 100), 'decimals' => (int) $this->text('decimals')];
            if ($data['name'] === '') {
                throw new \DomainException('The name is required.');
            }
            if ($data['decimals'] < 0 || $data['decimals'] > 4) {
                throw new \DomainException('Quantities have 0 to 4 decimals.');
            }
            if ($id === '') {
                $id = (string) Model::on($db, 'erp_units')->save($data);
            } elseif (Model::on($db, 'erp_units')->where('id', $id)->whereNull('deleted_at')->update($data) !== 1) {
                throw new \DomainException('This unit no longer exists.');
            }

            return ['message' => "Unit \"{$data['name']}\" saved.", 'id' => $id, 'details' => $data];
        });
    }

    public function delete(string $id): void
    {
        $this->act('catalog.manage', 'catalog.unit.delete', static function (Connection $db) use ($id): array {
            Model::on($db, 'erp_units')->where('id', $id)->whereNull('deleted_at')
                ->update(['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()]);

            return ['message' => 'Unit moved to the trash.', 'id' => $id];
        });
    }
}
