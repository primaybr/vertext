<?php

declare(strict_types=1);

namespace App\Modules\ErpAccounting\Controllers\Admin;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Reports;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use Core\Database\Connection;
use Core\Model;

class AccountsController extends ErpController
{
    protected string $module = 'erp-accounting';

    public function index(): void
    {
        $this->requirePermission('erp.accounting.view');
        $orm    = new Model('erp_accounts');
        $groups = [];
        foreach ($orm->orderBy('code', 'ASC')->get() ?: [] as $account) {
            $groups[$account['category']][] = $account;
        }
        $roles = [];
        foreach (Accounts::roles($orm->db) as $role => $accountId) {
            $roles[$accountId][] = Accounts::ROLES[$role][0] ?? $role;
        }

        $this->adminRender('modules/erp-accounting/admin/accounts', [
            'groups' => array_filter(array_replace(array_fill_keys(array_keys(Accounts::CATEGORIES), []), $groups)),
            'roles'  => $roles, 'balances' => Reports::balances($orm->db, null, date('Y-m-d')),
        ], 'Accounts', 'erp-accounting.accounts');
    }

    /** Choices for a select with data-ajax-url. */
    public function search(): void
    {
        $this->requirePermission('erp.accounting.view');
        $query = $this->db('erp_accounts')->select('id, code, name')->where('is_active', 1);
        if ($this->query('q') !== '') {
            $query->whereRaw("CONCAT(code, ' ', name) ILIKE :search", [':search' => '%' . addcslashes($this->query('q'), '%_\\') . '%']);
        }
        $accounts = $query->orderBy('code', 'ASC')->limitOffset(100)->get() ?: [];
        $this->json(array_map(static fn(array $a): array => ['value' => $a['id'], 'label' => "{$a['code']} {$a['name']}"], $accounts));
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('erp.accounting.accounts');
        $this->renderPartial('modules/erp-accounting/admin/_account_form', [
            'account' => $id === '' ? ['is_active' => 1] : $this->find('erp_accounts', $id),
            'action'  => $this->baseUrl . '/admin/erp/accounting/accounts/' . ($id === '' ? 'store' : "{$id}/update"),
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('erp.accounting.accounts', $id === '' ? 'erp.account.create' : 'erp.account.update', function (Connection $db) use ($id): array {
            $data = [
                'code' => $this->code('code'), 'name' => $this->text('name', 120), 'category' => $this->text('category'),
                'description' => $this->text('description'), 'is_active' => $id === '' || $this->text('is_active') === '1' ? 1 : 0,
            ];

            return ['message' => "Account \"{$data['name']}\" saved.", 'id' => Accounts::save($db, $id === '' ? null : $id, $data), 'details' => $data];
        });
    }

    public function delete(string $id): void
    {
        $this->act('erp.accounting.accounts', 'erp.account.delete', static function (Connection $db) use ($id): array {
            $name = Accounts::delete($db, $id);

            return ['message' => "Account \"{$name}\" deleted.", 'id' => $id, 'details' => ['name' => $name]];
        });
    }

    public function rolesForm(): void
    {
        $this->requirePermission('erp.accounting.accounts');
        $orm = new Model('erp_accounts');
        $this->renderPartial('modules/erp-accounting/admin/_roles_form', [
            'accounts' => $orm->where('is_active', 1)->orderBy('code', 'ASC')->get() ?: [], 'chosen' => Accounts::roles($orm->db),
        ]);
    }

    public function saveRoles(): void
    {
        $this->act('erp.accounting.accounts', 'erp.account.defaults', function (Connection $db): array {
            $accounts = [];
            foreach (array_keys(Accounts::ROLES) as $role) {
                $accounts[$role] = $this->text($role);
            }
            Accounts::setRoles($db, $accounts);

            return ['message' => 'Default accounts saved.', 'details' => $accounts];
        });
    }

    public function chartForm(): void
    {
        $this->requirePermission('erp.accounting.accounts');
        $this->renderPartial('modules/erp-accounting/admin/_chart_form', [
            'charts' => Accounts::charts(), 'suggested' => Company::current()['country'] === 'ID' ? 'indonesia' : 'general',
        ]);
    }

    public function loadChart(): void
    {
        $this->act('erp.accounting.accounts', 'erp.account.chart', function (Connection $db): array {
            $chart = $this->text('chart');

            return ['message' => Accounts::loadChart($db, $chart) . ' accounts added.', 'details' => ['chart' => $chart]];
        });
    }
}
