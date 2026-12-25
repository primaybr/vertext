<?php

declare(strict_types=1);

namespace App\Modules\ErpSales\Controllers\Admin;

use App\Modules\ErpCore\Money;
use App\Modules\ErpSales\Invoices;
use App\Modules\ErpSales\Payments;
use App\Modules\ErpCore\Company;
use Core\Database\Connection;
use Core\Model;

/** Payments from customers. */
class PaymentsController extends SalesController
{
    public function index(): void
    {
        $this->requirePermission('erp.sales.view');
        $search = $this->query('search');
        $query  = function () use ($search): Model {
            $query = $this->db('erp_sales_payments')->join('erp_contacts c', 'c.id = erp_sales_payments.customer_id', 'INNER')->join('erp_accounts a', 'a.id = erp_sales_payments.account_id', 'INNER');

            return $search === '' ? $query : $query->whereRaw("CONCAT_WS(' ', erp_sales_payments.number, erp_sales_payments.reference, c.name) ILIKE :search", [':search' => self::like($search)]);
        };
        $pager = $this->pager((int) $query()->totalRows(), self::PER_PAGE);

        $this->adminRender('modules/erp-sales/admin/payments', [
            'payments' => $query()->select('erp_sales_payments.*, c.name AS customer, a.name AS account')->orderBy('erp_sales_payments.payment_date', 'DESC')->orderBy('erp_sales_payments.created_at', 'DESC')
                ->limitOffset(self::PER_PAGE, $pager['offset'])->get() ?: [],
            'search' => $search,
        ] + $pager, 'Payments', 'erp-sales.payments');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.sales.view');
        $payment = $this->db('erp_sales_payments')->select('erp_sales_payments.*, c.name AS customer, a.code AS account_code, a.name AS account')
            ->join('erp_contacts c', 'c.id = erp_sales_payments.customer_id', 'INNER')->join('erp_accounts a', 'a.id = erp_sales_payments.account_id', 'INNER')->where('erp_sales_payments.id', $id)->get(1) ?: $this->missing('/payments');

        $this->adminRender('modules/erp-sales/admin/payment', [
            'payment' => $payment, 'journalUrl' => $this->journalUrl($payment['journal_id']),
            'invoices'   => $this->db('erp_sales_payment_invoices')->select('erp_sales_payment_invoices.amount AS paid, b.*')->join('erp_sales_invoices b', 'b.id = erp_sales_payment_invoices.invoice_id', 'INNER')
                ->where('erp_sales_payment_invoices.payment_id', $id)->orderBy('b.due_on', 'ASC')->get() ?: [],
        ], $payment['number'], 'erp-sales.payments');
    }

    public function form(string $invoiceId): void
    {
        $this->requirePermission('erp.sales.payments');
        $invoice = $this->find('erp_sales_invoices', $invoiceId);
        $this->renderPartial('modules/erp-sales/admin/_payment_form', [
            'invoiceId' => $invoiceId, 'invoices' => Invoices::unpaid((new Model('erp_sales_invoices'))->db, $invoice['customer_id']), 'company' => Company::current(),
            'accounts' => $this->db('erp_accounts')->where('category', 'cash')->where('is_active', 1)->orderBy('code', 'ASC')->get() ?: [], 'action' => $this->baseUrl . self::URL . "/invoices/{$invoiceId}/pay",
        ]);
    }

    public function store(string $invoiceId): void
    {
        $this->act('erp.sales.payments', 'erp.sales.payment', function (Connection $db) use ($invoiceId): array {
            $invoice    = Model::on($db, 'erp_sales_invoices')->where('id', $invoiceId)->get(1) ?: throw new \DomainException('This invoice no longer exists.');
            $amounts = [];
            foreach ($this->rows(['invoice_id', 'amount']) as $row) {
                $amounts[$row['invoice_id']] = $row['amount'] === '' ? '0' : Money::parse($row['amount']);
            }
            $id = Payments::post($db, $invoice['customer_id'], ['date' => $this->text('date'), 'account_id' => $this->text('account_id'), 'reference' => $this->text('reference', 100)], $amounts);

            return ['message' => 'The payment is booked.', 'id' => $id, 'details' => ['total' => Money::add('0', ...array_values($amounts))], 'redirect' => self::URL . "/payments/{$id}", 'after' => static function () use ($amounts): void {
                $db = (new Model('erp_sales_invoices'))->db;
                foreach (array_keys($amounts) as $invoiceId) {
                    if (!Money::isZero($amounts[$invoiceId]) && Money::isZero(Invoices::open($db, $invoiceId))) {
                        Invoices::announce($invoiceId, 'erp.invoice.paid');
                    }
                }
            }];
        });
    }

    public function reversal(string $id): void
    {
        $this->requirePermission('erp.sales.payments');
        $this->askReversal('This takes the payment back out of the books. The invoices it paid are open again.', $this->find('erp_sales_payments', $id)['payment_date'], self::URL . "/payments/{$id}/reverse");
    }

    public function reverse(string $id): void
    {
        $this->act('erp.sales.payments', 'erp.sales.payment-reverse', function (Connection $db) use ($id): array {
            $reason = $this->text('reason', 150);
            Payments::reverse($db, $id, $this->text('date'), $reason);

            return ['message' => 'The payment is reversed.', 'id' => $id, 'details' => ['reason' => $reason], 'redirect' => self::URL . "/payments/{$id}"];
        });
    }
}
