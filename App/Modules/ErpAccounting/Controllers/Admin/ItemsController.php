<?php

declare(strict_types=1);

namespace App\Modules\ErpAccounting\Controllers\Admin;

use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpAccounting\Reports;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use Core\Database\Connection;
use Core\Model;

/** Open receivables and payables: by contact with their age, and item by item. */
class ItemsController extends ErpController
{
    protected string $module = 'erp-accounting';

    private const CATEGORY = ['receivables' => 'receivable', 'payables' => 'payable'];

    public function index(string $side): void
    {
        $this->requirePermission('erp.accounting.view');
        $date = $this->query('date');
        try {
            Period::checkDate($date);
        } catch (\DomainException) {
            $date = date('Y-m-d');
        }
        $ageing = Reports::ageing((new Model('erp_accounts'))->db, self::CATEGORY[$side], $date);
        if ($this->query('export') === 'csv') {
            $columns = [...array_keys(Reports::BUCKETS), 'total'];
            $this->csv("{$side}-{$date}", ['Contact', ...array_values(Reports::BUCKETS), 'Total'],
                array_map(static fn(array $row): array => [$row['contact_name'], ...array_map(static fn(string $column): string => $row[$column], $columns)], $ageing['rows']));
        }

        $this->adminRender('modules/erp-accounting/admin/ageing', ['side' => $side, 'date' => $date] + $ageing, ucfirst($side), "erp-accounting.{$side}");
    }

    public function contact(string $side, string $contactId): void
    {
        $this->requirePermission('erp.accounting.view');
        $orm     = new Model('erp_contacts');
        $contact = $orm->where('id', $contactId)->get(1);
        if (!$contact) {
            $this->flash('error', 'This contact no longer exists.');
            $this->redirect($this->baseUrl . "/admin/erp/accounting/{$side}");
        }
        $items = Reports::openItems($orm->db, self::CATEGORY[$side], null, $contactId);

        $this->adminRender('modules/erp-accounting/admin/items', [
            'side' => $side, 'contact' => $contact, 'items' => $items, 'total' => Money::add('0', ...array_column($items, 'open')),
            'canMatch' => count(array_unique(array_map(static fn(array $item): bool => Money::cmp($item['open'], '0') > 0, $items))) === 2,
            'matches'  => $this->matches($contactId, self::CATEGORY[$side]),
        ], $contact['name'], "erp-accounting.{$side}");
    }

    public function matchAll(string $side, string $contactId): void
    {
        $this->act('erp.accounting.post', 'erp.items.match_all', static function (Connection $db) use ($side, $contactId): array {
            $matches = Ledger::settleOldest($db, $contactId, self::CATEGORY[$side]);

            return ['message' => $matches === 0 ? 'There was nothing to match.' : 'Matched with the oldest items.', 'id' => $contactId, 'details' => ['matches' => $matches]];
        });
    }

    public function matchForm(string $side, string $contactId): void
    {
        $this->requirePermission('erp.accounting.post');
        $items = Reports::openItems((new Model('erp_accounts'))->db, self::CATEGORY[$side], null, $contactId);
        $this->renderPartial('modules/erp-accounting/admin/_match_form', [
            'debits'  => array_filter($items, static fn(array $item): bool => !Money::isZero($item['debit'])),
            'credits' => array_filter($items, static fn(array $item): bool => !Money::isZero($item['credit'])),
            'action'  => $this->baseUrl . "/admin/erp/accounting/{$side}/{$contactId}/match",
        ]);
    }

    public function match(string $side, string $contactId): void
    {
        $this->act('erp.accounting.post', 'erp.items.match', function (Connection $db) use ($contactId): array {
            [$debit, $credit] = [$this->text('debit_id'), $this->text('credit_id')];
            if (preg_match('/^([a-f0-9\-]{36}){2}$/D', $debit . $credit) !== 1) {
                throw new \DomainException('Choose one item on each side.');
            }
            $amount = $this->text('amount');
            Ledger::settle($db, $debit, $credit, $amount === '' ? null : Money::parse($amount));

            return ['message' => 'Matched.', 'id' => $contactId, 'details' => ['debit' => $debit, 'credit' => $credit, 'amount' => $amount]];
        });
    }

    public function undo(string $id): void
    {
        $this->act('erp.accounting.post', 'erp.items.unmatch', static function (Connection $db) use ($id): array {
            Ledger::unsettle($db, $id);

            return ['message' => 'The items are open again.', 'id' => $id];
        });
    }

    private function matches(string $contactId, string $category): array
    {
        return $this->db('erp_settlements')
            ->select('erp_settlements.id, erp_settlements.amount, erp_settlements.settled_on, dj.number AS debit_number, dj.id AS debit_journal, cj.number AS credit_number, cj.id AS credit_journal,
                (dj.reversal_of = cj.id OR cj.reversal_of = dj.id) AS is_reversal')
            ->join('erp_journal_lines d', 'd.id = erp_settlements.debit_line_id', 'INNER')->join('erp_journals dj', 'dj.id = d.journal_id', 'INNER')
            ->join('erp_journal_lines c', 'c.id = erp_settlements.credit_line_id', 'INNER')->join('erp_journals cj', 'cj.id = c.journal_id', 'INNER')
            ->join('erp_accounts a', 'a.id = d.account_id', 'INNER')
            ->where('d.contact_id', $contactId)->where('a.category', $category)->whereNull('erp_settlements.ended_on')
            ->orderBy('erp_settlements.created_at', 'DESC')->limitOffset(50)->get() ?: [];
    }
}
