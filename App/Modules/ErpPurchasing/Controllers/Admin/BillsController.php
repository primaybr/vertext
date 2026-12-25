<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing\Controllers\Admin;

use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Money;
use App\Modules\ErpPurchasing\Bills;
use Core\Database\Connection;
use Core\Model;

/** Supplier bills and credit notes. */
class BillsController extends PurchasingController
{
    private const FILTERS = ['' => 'TRUE', 'draft' => "b.status = 'draft'", 'open' => "b.status = 'posted' AND " . Bills::OPEN . ' > 0', 'overdue' => "b.status = 'posted' AND b.kind = 'bill' AND b.due_on < :today AND " . Bills::OPEN . ' > 0'];

    public function index(): void
    {
        $this->requirePermission('erp.purchasing.view');
        $filter = isset(self::FILTERS[$this->query('filter')]) ? $this->query('filter') : '';
        $search = $this->query('search');
        $db     = (new Model('erp_purchase_bills'))->db;
        $rows   = static function (string $columns, string $filter, string $tail = '') use ($db, $search): array {
            $db->query("SELECT {$columns} FROM erp_purchase_bills b JOIN erp_contacts c ON c.id = b.supplier_id LEFT JOIN erp_purchase_orders o ON o.id = b.order_id WHERE " . self::FILTERS[$filter]
                . ($search === '' ? '' : " AND CONCAT_WS(' ', b.number, b.reference, o.number, c.name) ILIKE :search") . " {$tail}");
            $db->arrayBind(($search === '' ? [] : [':search' => self::like($search)]) + ($filter === 'overdue' ? [':today' => date('Y-m-d')] : []));

            return $db->resultSet() ?: [];
        };
        $counts = [];
        foreach (array_keys(self::FILTERS) as $key) {
            $counts[$key] = (int) $rows('COUNT(*) AS n', $key)[0]['n'];
        }
        $pager = $this->pager($counts[$filter], self::PER_PAGE);

        $this->adminRender('modules/erp-purchasing/admin/bills', [
            'bills'  => $rows('b.*, c.name AS supplier, o.number AS order_number, ' . Bills::OPEN . ' AS open', $filter, 'ORDER BY ' . ($filter === 'overdue' ? 'b.due_on, b.number' : 'b.bill_date DESC, b.created_at DESC') . ' LIMIT ' . self::PER_PAGE . " OFFSET {$pager['offset']}"),
            'filter' => $filter, 'search' => $search, 'counts' => $counts,
        ] + $pager, 'Supplier Bills', 'erp-purchasing.bills');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.purchasing.view');
        $bill = $this->bill($id);
        $db   = (new Model('erp_purchase_bills'))->db;

        $this->adminRender('modules/erp-purchasing/admin/bill', [
            'bill' => $bill, 'lines' => $this->lines($id), 'open' => Bills::open($db, $id), 'journalUrl' => $this->journalUrl($bill['journal_id']),
            'payments' => $this->db('erp_purchase_payment_bills')->select('erp_purchase_payment_bills.amount, p.id, p.number, p.payment_date, p.status')->join('erp_purchase_payments p', 'p.id = erp_purchase_payment_bills.payment_id', 'INNER')
                ->where('erp_purchase_payment_bills.bill_id', $id)->orderBy('p.payment_date', 'ASC')->get() ?: [],
        ], $bill['number'] ?? 'Draft ' . Bills::KINDS[$bill['kind']], 'erp-purchasing.bills');
    }

    public function form(string $kind): void
    {
        $this->requirePermission('erp.purchasing.bills');
        $orderId = $this->query('order');
        $bill    = ['kind' => $kind, 'bill_date' => date('Y-m-d'), 'order_id' => null];
        $lines   = [];
        if (preg_match('/^[a-f0-9\-]{36}$/D', $orderId) === 1) {
            $this->find('erp_purchase_orders', $orderId);
            $order = $this->db('erp_purchase_orders')->select('erp_purchase_orders.*, c.name AS supplier')->join('erp_contacts c', 'c.id = erp_purchase_orders.supplier_id', 'INNER')->where('erp_purchase_orders.id', $orderId)->get(1);
            $bill  = ['order_id' => $orderId, 'order_number' => $order['number'], 'supplier_id' => $order['supplier_id'], 'supplier' => $order['supplier']] + $bill;
            $lines = Bills::proposal((new Model('erp_purchase_bills'))->db, $kind, $orderId);
        }
        $this->renderForm($bill, $lines, "/bills/new/{$kind}");
    }

    public function editForm(string $id): void
    {
        $this->requirePermission('erp.purchasing.bills');
        $this->find('erp_purchase_bills', $id);
        $this->renderForm($this->bill($id), $this->lines($id), "/bills/{$id}/update");
    }

    private function renderForm(array $bill, array $lines, string $action): void
    {
        $this->renderPartial('modules/erp-purchasing/admin/_bill_form', ['bill' => $bill, 'lines' => $lines, 'company' => Company::current(), 'action' => $this->baseUrl . self::URL . $action] + $this->choices($lines));
    }

    public function store(string $kind): void
    {
        $this->act('erp.purchasing.bills', 'erp.bill.draft', function (Connection $db) use ($kind): array {
            $id = Bills::saveDraft($db, null, ['kind' => $kind, 'order_id' => $this->text('order_id') ?: null] + $this->header(), $this->documentLines(['order_line_id']));

            return ['message' => 'Draft saved. It counts once it is posted.', 'id' => $id, 'redirect' => self::URL . "/bills/{$id}"];
        });
    }

    public function update(string $id): void
    {
        $this->act('erp.purchasing.bills', 'erp.bill.draft', function (Connection $db) use ($id): array {
            Bills::saveDraft($db, $id, $this->header(), $this->documentLines(['order_line_id']));

            return ['message' => 'Draft saved.', 'id' => $id, 'redirect' => self::URL . "/bills/{$id}"];
        });
    }

    public function post(string $id): void
    {
        $this->act('erp.purchasing.bills', 'erp.bill.post', static function (Connection $db) use ($id): array {
            $number = Bills::post($db, $id);

            return ['message' => "Posted as {$number}.", 'id' => $id, 'details' => ['number' => $number]];
        });
    }

    public function delete(string $id): void
    {
        $this->act('erp.purchasing.bills', 'erp.bill.delete', static function (Connection $db) use ($id): array {
            Bills::deleteDraft($db, $id);

            return ['message' => 'Draft deleted.', 'id' => $id, 'redirect' => self::URL . '/bills'];
        });
    }

    public function reversal(string $id): void
    {
        $this->requirePermission('erp.purchasing.bills');
        $this->askReversal('This takes the document back out of the books. Enter it again if it only contained a mistake.', $this->find('erp_purchase_bills', $id)['bill_date'], self::URL . "/bills/{$id}/reverse");
    }

    public function reverse(string $id): void
    {
        $this->act('erp.purchasing.bills', 'erp.bill.reverse', function (Connection $db) use ($id): array {
            $reason = $this->text('reason', 150);
            Bills::reverse($db, $id, $this->text('date'), $reason);

            return ['message' => 'The document is reversed.', 'id' => $id, 'details' => ['reason' => $reason], 'redirect' => self::URL . "/bills/{$id}"];
        });
    }

    private function header(): array
    {
        return [
            'supplier_id' => $this->text('supplier_id'), 'bill_date' => $this->text('date'), 'due_on' => $this->text('due_on'), 'reference' => $this->text('reference', 100), 'note' => $this->text('note', 1000),
            'rounding' => $this->text('rounding') === '' ? '0' : Money::parse($this->text('rounding')),
        ];
    }

    private function bill(string $id): array
    {
        return $this->db('erp_purchase_bills')->select('erp_purchase_bills.*, c.name AS supplier, o.number AS order_number')->join('erp_contacts c', 'c.id = erp_purchase_bills.supplier_id', 'INNER')
            ->join('erp_purchase_orders o', 'o.id = erp_purchase_bills.order_id', 'LEFT')->where('erp_purchase_bills.id', $id)->get(1) ?: $this->missing('/bills');
    }

    private function lines(string $id): array
    {
        return $this->db('erp_purchase_bill_lines')->select('erp_purchase_bill_lines.*, p.code AS product_code, u.code AS unit, a.code AS account_code, a.name AS account_name, t.name AS tax_name')
            ->join('erp_products p', 'p.id = erp_purchase_bill_lines.product_id', 'LEFT')->join('erp_units u', 'u.id = p.unit_id', 'LEFT')->join('erp_accounts a', 'a.id = erp_purchase_bill_lines.account_id', 'LEFT')
            ->join('erp_taxes t', 't.id = erp_purchase_bill_lines.tax_id', 'LEFT')->where('erp_purchase_bill_lines.bill_id', $id)->orderBy('erp_purchase_bill_lines.position', 'ASC')->get() ?: [];
    }
}
