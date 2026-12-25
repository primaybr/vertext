<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing\Controllers\Admin;

use App\Modules\ErpCore\Money;
use App\Modules\ErpPurchasing\Bills;
use App\Modules\ErpPurchasing\Payments;
use App\Modules\ErpCore\Company;
use Core\Database\Connection;
use Core\Model;

/** Payments to suppliers. */
class PaymentsController extends PurchasingController
{
    public function index(): void
    {
        $this->requirePermission('erp.purchasing.view');
        $search = $this->query('search');
        $query  = function () use ($search): Model {
            $query = $this->db('erp_purchase_payments')->join('erp_contacts c', 'c.id = erp_purchase_payments.supplier_id', 'INNER')->join('erp_accounts a', 'a.id = erp_purchase_payments.account_id', 'INNER');

            return $search === '' ? $query : $query->whereRaw("CONCAT_WS(' ', erp_purchase_payments.number, erp_purchase_payments.reference, c.name) ILIKE :search", [':search' => self::like($search)]);
        };
        $pager = $this->pager((int) $query()->totalRows(), self::PER_PAGE);

        $this->adminRender('modules/erp-purchasing/admin/payments', [
            'payments' => $query()->select('erp_purchase_payments.*, c.name AS supplier, a.name AS account')->orderBy('erp_purchase_payments.payment_date', 'DESC')->orderBy('erp_purchase_payments.created_at', 'DESC')
                ->limitOffset(self::PER_PAGE, $pager['offset'])->get() ?: [],
            'search' => $search,
        ] + $pager, 'Payments', 'erp-purchasing.payments');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.purchasing.view');
        $payment = $this->db('erp_purchase_payments')->select('erp_purchase_payments.*, c.name AS supplier, a.code AS account_code, a.name AS account')
            ->join('erp_contacts c', 'c.id = erp_purchase_payments.supplier_id', 'INNER')->join('erp_accounts a', 'a.id = erp_purchase_payments.account_id', 'INNER')->where('erp_purchase_payments.id', $id)->get(1) ?: $this->missing('/payments');

        $this->adminRender('modules/erp-purchasing/admin/payment', [
            'payment' => $payment, 'journalUrl' => $this->journalUrl($payment['journal_id']),
            'bills'   => $this->db('erp_purchase_payment_bills')->select('erp_purchase_payment_bills.amount AS paid, b.*')->join('erp_purchase_bills b', 'b.id = erp_purchase_payment_bills.bill_id', 'INNER')
                ->where('erp_purchase_payment_bills.payment_id', $id)->orderBy('b.due_on', 'ASC')->get() ?: [],
        ], $payment['number'], 'erp-purchasing.payments');
    }

    public function form(string $billId): void
    {
        $this->requirePermission('erp.purchasing.pay');
        $bill = $this->find('erp_purchase_bills', $billId);
        $this->renderPartial('modules/erp-purchasing/admin/_payment_form', [
            'billId' => $billId, 'bills' => Bills::unpaid((new Model('erp_purchase_bills'))->db, $bill['supplier_id']), 'company' => Company::current(),
            'accounts' => $this->db('erp_accounts')->where('category', 'cash')->where('is_active', 1)->orderBy('code', 'ASC')->get() ?: [], 'action' => $this->baseUrl . self::URL . "/bills/{$billId}/pay",
        ]);
    }

    public function store(string $billId): void
    {
        $this->act('erp.purchasing.pay', 'erp.supplier.pay', function (Connection $db) use ($billId): array {
            $bill    = Model::on($db, 'erp_purchase_bills')->where('id', $billId)->get(1) ?: throw new \DomainException('This bill no longer exists.');
            $amounts = [];
            foreach ($this->rows(['bill_id', 'amount']) as $row) {
                $amounts[$row['bill_id']] = $row['amount'] === '' ? '0' : Money::parse($row['amount']);
            }
            $id = Payments::post($db, $bill['supplier_id'], ['date' => $this->text('date'), 'account_id' => $this->text('account_id'), 'reference' => $this->text('reference', 100)], $amounts);

            return ['message' => 'The payment is booked.', 'id' => $id, 'details' => ['total' => Money::add('0', ...array_values($amounts))], 'redirect' => self::URL . "/payments/{$id}"];
        });
    }

    public function reversal(string $id): void
    {
        $this->requirePermission('erp.purchasing.pay');
        $this->askReversal('This takes the payment back out of the books. The bills it paid are open again.', $this->find('erp_purchase_payments', $id)['payment_date'], self::URL . "/payments/{$id}/reverse");
    }

    public function reverse(string $id): void
    {
        $this->act('erp.purchasing.pay', 'erp.supplier.pay-reverse', function (Connection $db) use ($id): array {
            $reason = $this->text('reason', 150);
            Payments::reverse($db, $id, $this->text('date'), $reason);

            return ['message' => 'The payment is reversed.', 'id' => $id, 'details' => ['reason' => $reason], 'redirect' => self::URL . "/payments/{$id}"];
        });
    }
}
