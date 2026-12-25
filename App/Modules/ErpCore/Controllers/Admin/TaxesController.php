<?php

declare(strict_types=1);

namespace App\Modules\ErpCore\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Tax;
use Core\Database\Connection;
use Core\Model;

class TaxesController extends ErpController
{
    public function index(): void
    {
        $this->requirePermission('erp.settings');
        $taxes = $this->db('erp_taxes')->whereNull('deleted_at')->orderBy('code', 'ASC')->get() ?: [];
        $rates = [];
        foreach ($this->db('erp_tax_rates')->orderBy('valid_from', 'DESC')->get() ?: [] as $rate) {
            $rates[$rate['tax_id']][] = $rate + ['label' => Tax::describe($rate)];
        }

        $this->adminRender('modules/erp-core/admin/taxes', ['taxes' => $taxes, 'rates' => $rates, 'today' => date('Y-m-d')], 'Taxes', 'erp-core.taxes');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('erp.settings');
        $this->renderPartial('modules/erp-core/admin/_tax_form', [
            'tax'    => $id === '' ? null : $this->find('erp_taxes', $id),
            'action' => $this->baseUrl . '/admin/erp/taxes/' . ($id === '' ? 'store' : "{$id}/update"),
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('erp.settings', $id === '' ? 'erp.tax.create' : 'erp.tax.update', function (Connection $db) use ($id): array {
            $data = ['code' => $this->code('code'), 'name' => $this->text('name', 100), 'description' => $this->text('description')];
            if ($data['name'] === '') {
                throw new \DomainException('The name is required.');
            }
            if ($id === '') {
                $id = (string) Model::on($db, 'erp_taxes')->save($data);
                Tax::setRate($db, $id, $this->postedRate());
            } elseif (Model::on($db, 'erp_taxes')->where('id', $id)->whereNull('deleted_at')->update($data) !== 1) {
                throw new \DomainException('This tax no longer exists.');
            }

            return ['message' => "Tax \"{$data['name']}\" saved.", 'id' => $id, 'details' => $data];
        });
    }

    public function delete(string $id): void
    {
        $this->act('erp.settings', 'erp.tax.delete', static function (Connection $db) use ($id): array {
            Model::on($db, 'erp_taxes')->where('id', $id)->whereNull('deleted_at')
                ->update(['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()]);

            return ['message' => 'Tax moved to the trash. Documents that use it are unchanged.', 'id' => $id];
        });
    }

    public function rateForm(string $id): void
    {
        $this->requirePermission('erp.settings');
        $this->renderPartial('modules/erp-core/admin/_rate_form', [
            'tax'    => $this->find('erp_taxes', $id),
            'action' => $this->baseUrl . "/admin/erp/taxes/{$id}/rate",
        ]);
    }

    public function storeRate(string $id): void
    {
        $this->act('erp.settings', 'erp.tax.rate', function (Connection $db) use ($id): array {
            if (!Model::on($db, 'erp_taxes')->select('id')->where('id', $id)->whereNull('deleted_at')->get(1)) {
                throw new \DomainException('This tax no longer exists.');
            }
            $rate = $this->postedRate();
            Tax::setRate($db, $id, $rate);

            return ['message' => 'Rate saved.', 'id' => $id, 'details' => $rate];
        });
    }

    public function deleteRate(string $id): void
    {
        $this->act('erp.settings', 'erp.tax.rate_delete', static function (Connection $db) use ($id): array {
            $rate = Model::on($db, 'erp_tax_rates')->where('id', $id)->get(1);
            if (!$rate) {
                throw new \DomainException('This rate no longer exists.');
            }
            $db->query('SELECT id FROM erp_taxes WHERE id = :id FOR UPDATE'); // so two people cannot delete the last two
            $db->arrayBind([':id' => $rate['tax_id']]);
            $db->execute();
            if ((int) Model::on($db, 'erp_tax_rates')->where('tax_id', $rate['tax_id'])->totalRows() < 2) {
                throw new \DomainException('A tax needs at least one rate. Delete the tax instead.');
            }
            Model::on($db, 'erp_tax_rates')->where('id', $id)->delete();

            return ['message' => 'Rate deleted.', 'id' => $rate['tax_id'], 'details' => ['rate' => $rate['rate'], 'valid_from' => $rate['valid_from']]];
        });
    }

    private function postedRate(): array
    {
        return [
            'rate' => Money::parse($this->text('rate')), 'base_numerator' => (int) $this->text('base_numerator'),
            'base_denominator' => (int) $this->text('base_denominator'), 'valid_from' => $this->text('valid_from'), 'source' => $this->text('source'),
        ];
    }
}
