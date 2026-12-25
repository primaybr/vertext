<?php

declare(strict_types=1);

namespace App\Modules\ErpCore\Controllers\Admin;

use App\CMS\Auth;
use Core\Database\Connection;
use Core\Model;

class UnitsController extends ErpController
{
    public function index(): void
    {
        $this->requirePermission('erp.settings');
        $this->adminRender('modules/erp-core/admin/units', [
            'units' => $this->db('erp_units')->whereNull('deleted_at')->orderBy('code', 'ASC')->get() ?: [],
        ], 'Units', 'erp-core.units');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('erp.settings');
        $this->renderPartial('modules/erp-core/admin/_unit_form', [
            'unit'   => $id === '' ? null : $this->find('erp_units', $id),
            'action' => $this->baseUrl . '/admin/erp/units/' . ($id === '' ? 'store' : "{$id}/update"),
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('erp.settings', $id === '' ? 'erp.unit.create' : 'erp.unit.update', function (Connection $db) use ($id): array {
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
        $this->act('erp.settings', 'erp.unit.delete', static function (Connection $db) use ($id): array {
            Model::on($db, 'erp_units')->where('id', $id)->whereNull('deleted_at')
                ->update(['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()]);

            return ['message' => 'Unit moved to the trash.', 'id' => $id];
        });
    }
}
