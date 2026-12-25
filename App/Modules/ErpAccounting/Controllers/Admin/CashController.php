<?php

declare(strict_types=1);

namespace App\Modules\ErpAccounting\Controllers\Admin;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpAccounting\Reports;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use App\Modules\ErpCore\Money;
use Core\Database\Connection;
use Core\Model;

/** Money received, paid, or moved between two cash or bank accounts, without having to think in debit and credit. */
class CashController extends ErpController
{
    protected string $module = 'erp-accounting';

    public function index(): void
    {
        $this->requirePermission('erp.accounting.view');
        $orm = new Model('erp_accounts');
        $this->adminRender('modules/erp-accounting/admin/cash', [
            'accounts' => $orm->where('category', 'cash')->orderBy('code', 'ASC')->get() ?: [],
            'balances' => Reports::balances($orm->db, null, date('Y-m-d')),
            'recent'   => $this->db('erp_journals')->where('source_type', 'cash')->orderBy('entry_date', 'DESC')->orderBy('created_at', 'DESC')->limitOffset(20)->get() ?: [],
        ], 'Cash and Bank', 'erp-accounting.cash');
    }

    public function form(string $kind): void
    {
        $this->requirePermission('erp.accounting.post');
        $this->renderPartial('modules/erp-accounting/admin/_cash_form', [
            'kind' => $kind, 'accounts' => $this->db('erp_accounts')->where('category', 'cash')->where('is_active', 1)->orderBy('code', 'ASC')->get() ?: [],
            'action' => $this->baseUrl . "/admin/erp/accounting/cash/{$kind}",
        ]);
    }

    public function store(string $kind): void
    {
        $this->act('erp.accounting.post', "erp.cash.{$kind}", function (Connection $db) use ($kind): array {
            $amount = Money::parse($this->text('amount'));
            if (Money::cmp($amount, '0') <= 0) {
                throw new \DomainException('Enter an amount greater than zero.');
            }
            $cash = $this->account($db, 'cash_id', true);
            $from = $kind === 'transfer' ? $this->account($db, 'from_id', true) : $this->account($db, 'account_id', false);
            if ($cash['id'] === $from['id']) {
                throw new \DomainException('Choose two different accounts.');
            }
            $contact   = $kind === 'transfer' ? '' : $this->text('contact_id');
            $cashLine  = ['account_id' => $cash['id'], $kind === 'out' ? 'credit' : 'debit' => $amount];
            $otherLine = ['account_id' => $from['id'], $kind === 'out' ? 'debit' : 'credit' => $amount, 'contact_id' => $contact];
            $id        = Ledger::post($db, [
                'date' => $this->text('date'), 'description' => $this->text('description'), 'reference' => $this->text('reference', 100), 'source_type' => 'cash', 'kind' => $kind,
            ], [$cashLine, $otherLine]);

            $matches = $contact !== '' && in_array($from['category'], Accounts::CONTROL, true) && $this->text('match') === '1'
                ? Ledger::settleOldest($db, $contact, $from['category']) : 0;

            return ['message' => 'Saved.' . ($matches > 0 ? ' Open items were matched.' : ''), 'id' => $id, 'details' => ['amount' => $amount]];
        });
    }

    private function account(Connection $db, string $field, bool $isCash): array
    {
        $id      = $this->text($field);
        $account = preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1 ? Model::on($db, 'erp_accounts')->where('id', $id)->get(1) : null;
        if (!$account || ($isCash && $account['category'] !== 'cash')) {
            throw new \DomainException($isCash ? 'Choose the cash or bank account.' : 'Choose what the money is for.');
        }

        return $account;
    }
}
