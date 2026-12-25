<?php

declare(strict_types=1);

namespace App\Modules\ErpSales\Controllers\Admin;

use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Money;
use App\Modules\ErpSales\Invoices;
use Core\Database\Connection;
use Core\Model;

/** Invoices and credit notes to customers. */
class InvoicesController extends SalesController
{
    private const FILTERS = ['' => 'TRUE', 'draft' => "i.status = 'draft'", 'open' => "i.status = 'posted' AND " . Invoices::OPEN . ' > 0', 'overdue' => "i.status = 'posted' AND i.kind = 'invoice' AND i.due_on < :today AND " . Invoices::OPEN . ' > 0'];

    public function index(): void
    {
        $this->requirePermission('erp.sales.view');
        $filter = isset(self::FILTERS[$this->query('filter')]) ? $this->query('filter') : '';
        $search = $this->query('search');
        $db     = (new Model('erp_sales_invoices'))->db;
        $rows   = static function (string $columns, string $filter, string $tail = '') use ($db, $search): array {
            $db->query("SELECT {$columns} FROM erp_sales_invoices i JOIN erp_contacts c ON c.id = i.customer_id LEFT JOIN erp_sales_orders o ON o.id = i.order_id WHERE " . self::FILTERS[$filter]
                . ($search === '' ? '' : " AND CONCAT_WS(' ', i.number, i.reference, o.number, c.name) ILIKE :search") . " {$tail}");
            $db->arrayBind(($search === '' ? [] : [':search' => self::like($search)]) + ($filter === 'overdue' ? [':today' => date('Y-m-d')] : []));

            return $db->resultSet() ?: [];
        };
        $counts = [];
        foreach (array_keys(self::FILTERS) as $key) {
            $counts[$key] = (int) $rows('COUNT(*) AS n', $key)[0]['n'];
        }
        $pager = $this->pager($counts[$filter], self::PER_PAGE);

        $this->adminRender('modules/erp-sales/admin/invoices', [
            'invoices'  => $rows('i.*, c.name AS customer, o.number AS order_number, ' . Invoices::OPEN . ' AS open', $filter, 'ORDER BY ' . ($filter === 'overdue' ? 'i.due_on, i.number' : 'i.invoice_date DESC, i.created_at DESC') . ' LIMIT ' . self::PER_PAGE . " OFFSET {$pager['offset']}"),
            'filter' => $filter, 'search' => $search, 'counts' => $counts,
        ] + $pager, 'Invoices', 'erp-sales.invoices');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.sales.view');
        $invoice = $this->invoice($id);
        $db   = (new Model('erp_sales_invoices'))->db;

        $this->adminRender('modules/erp-sales/admin/invoice', [
            'invoice' => $invoice, 'lines' => $this->lines($id), 'open' => Invoices::open($db, $id), 'journalUrl' => $this->journalUrl($invoice['journal_id']),
            'payments' => $this->db('erp_sales_payment_invoices')->select('erp_sales_payment_invoices.amount, p.id, p.number, p.payment_date, p.status')->join('erp_sales_payments p', 'p.id = erp_sales_payment_invoices.payment_id', 'INNER')
                ->where('erp_sales_payment_invoices.invoice_id', $id)->orderBy('p.payment_date', 'ASC')->get() ?: [],
        ], $invoice['number'] ?? 'Draft ' . Invoices::KINDS[$invoice['kind']], 'erp-sales.invoices');
    }

    public function form(string $kind): void
    {
        $this->requirePermission('erp.sales.invoices');
        $orderId = $this->query('order');
        $invoice    = ['kind' => $kind, 'invoice_date' => date('Y-m-d'), 'order_id' => null];
        $lines   = [];
        if (preg_match('/^[a-f0-9\-]{36}$/D', $orderId) === 1) {
            $this->find('erp_sales_orders', $orderId);
            $order = $this->db('erp_sales_orders')->select('erp_sales_orders.*, c.name AS customer')->join('erp_contacts c', 'c.id = erp_sales_orders.customer_id', 'INNER')->where('erp_sales_orders.id', $orderId)->get(1);
            $invoice  = ['order_id' => $orderId, 'order_number' => $order['number'], 'reference' => $order['reference'], 'customer_id' => $order['customer_id'], 'customer' => $order['customer']] + $invoice;
            $lines = Invoices::proposal((new Model('erp_sales_invoices'))->db, $kind, $orderId);
        }
        $this->renderForm($invoice, $lines, "/invoices/new/{$kind}");
    }

    public function editForm(string $id): void
    {
        $this->requirePermission('erp.sales.invoices');
        $this->find('erp_sales_invoices', $id);
        $this->renderForm($this->invoice($id), $this->lines($id), "/invoices/{$id}/update");
    }

    private function renderForm(array $invoice, array $lines, string $action): void
    {
        $this->renderPartial('modules/erp-sales/admin/_invoice_form', ['invoice' => $invoice, 'lines' => $lines, 'company' => Company::current(), 'action' => $this->baseUrl . self::URL . $action] + $this->choices($lines));
    }

    public function store(string $kind): void
    {
        $this->act('erp.sales.invoices', 'erp.invoice.draft', function (Connection $db) use ($kind): array {
            $id = Invoices::saveDraft($db, null, ['kind' => $kind, 'order_id' => $this->text('order_id') ?: null] + $this->header(), $this->documentLines(['order_line_id']));

            return ['message' => 'Draft saved. It counts once it is posted.', 'id' => $id, 'redirect' => self::URL . "/invoices/{$id}"];
        });
    }

    public function update(string $id): void
    {
        $this->act('erp.sales.invoices', 'erp.invoice.draft', function (Connection $db) use ($id): array {
            Invoices::saveDraft($db, $id, $this->header(), $this->documentLines(['order_line_id']));

            return ['message' => 'Draft saved.', 'id' => $id, 'redirect' => self::URL . "/invoices/{$id}"];
        });
    }

    public function post(string $id): void
    {
        $this->act('erp.sales.invoices', 'erp.invoice.post', static function (Connection $db) use ($id): array {
            $number = Invoices::post($db, $id);

            return ['message' => "Posted as {$number}.", 'id' => $id, 'details' => ['number' => $number], 'after' => static fn() => Invoices::announce($id)];
        });
    }

    public function print(string $id): void
    {
        $this->requirePermission('erp.sales.view');
        $invoice = $this->invoice($id);
        $totals  = ['Net' => Money::format($invoice['net'])];
        foreach (json_decode($invoice['taxes'], true) as $tax) {
            $totals["{$tax['name']} {$tax['rate']}"] = Money::format($tax['amount']);
        }
        if (!Money::isZero($invoice['rounding'])) {
            $totals['Rounding'] = Money::format($invoice['rounding']);
        }
        $date     = static fn(string $value): string => date('M j, Y', (int) strtotime($value));
        $isCredit = $invoice['kind'] === 'credit';

        $this->printDocument([
            'title' => Invoices::KINDS[$invoice['kind']], 'number' => $invoice['number'] ?? '', 'mark' => $invoice['status'] === 'posted' ? '' : ucfirst($invoice['status']),
            'party_label' => $isCredit ? 'Credit to' : 'Invoice to', 'party' => $invoice['customer_name'] ?: $invoice['customer'],
            'party_address' => trim($invoice['customer_address'] . ($invoice['customer_tax_number'] === '' ? '' : "\nTax number {$invoice['customer_tax_number']}")),
            'facts' => ['Date' => $date($invoice['invoice_date']), 'Due' => $isCredit ? '' : $date($invoice['due_on']), 'Your reference' => $invoice['reference'], 'Our order' => $invoice['order_number'] ?? ''],
            'columns' => ['Description' => false, 'Quantity' => true, 'Price' => true, 'Discount' => true, 'Amount' => true],
            'rows' => array_map(static fn(array $l): array => [
                $l['description'], trim(Money::plain($l['quantity']) . " {$l['unit']}"), Money::format($l['unit_price']), Money::isZero($l['discount']) ? '' : Money::plain($l['discount']) . '%', Money::format($l['net']),
            ], $this->lines($id)),
            'totals' => $totals + ['Total' => Money::withSymbol($invoice['total'])], 'note' => $invoice['note'], 'footer' => $isCredit ? '' : Company::current()['payment_details'],
        ]);
    }

    public function delete(string $id): void
    {
        $this->act('erp.sales.invoices', 'erp.invoice.delete', static function (Connection $db) use ($id): array {
            Invoices::deleteDraft($db, $id);

            return ['message' => 'Draft deleted.', 'id' => $id, 'redirect' => self::URL . '/invoices'];
        });
    }

    public function reversal(string $id): void
    {
        $this->requirePermission('erp.sales.invoices');
        $this->askReversal('This takes the document back out of the books. Enter it again if it only contained a mistake.', $this->find('erp_sales_invoices', $id)['invoice_date'], self::URL . "/invoices/{$id}/reverse");
    }

    public function reverse(string $id): void
    {
        $this->act('erp.sales.invoices', 'erp.invoice.reverse', function (Connection $db) use ($id): array {
            $reason = $this->text('reason', 150);
            Invoices::reverse($db, $id, $this->text('date'), $reason);

            return ['message' => 'The document is reversed.', 'id' => $id, 'details' => ['reason' => $reason], 'redirect' => self::URL . "/invoices/{$id}"];
        });
    }

    private function header(): array
    {
        return [
            'customer_id' => $this->text('customer_id'), 'invoice_date' => $this->text('date'), 'due_on' => $this->text('due_on'), 'reference' => $this->text('reference', 100), 'note' => $this->text('note', 1000),
            'rounding' => $this->text('rounding') === '' ? '0' : Money::parse($this->text('rounding')),
        ];
    }

    private function invoice(string $id): array
    {
        return $this->db('erp_sales_invoices')->select('erp_sales_invoices.*, c.name AS customer, o.number AS order_number')->join('erp_contacts c', 'c.id = erp_sales_invoices.customer_id', 'INNER')
            ->join('erp_sales_orders o', 'o.id = erp_sales_invoices.order_id', 'LEFT')->where('erp_sales_invoices.id', $id)->get(1) ?: $this->missing('/invoices');
    }

    private function lines(string $id): array
    {
        return $this->db('erp_sales_invoice_lines')->select('erp_sales_invoice_lines.*, p.code AS product_code, u.code AS unit, a.code AS account_code, a.name AS account_name, t.name AS tax_name')
            ->join('erp_products p', 'p.id = erp_sales_invoice_lines.product_id', 'LEFT')->join('erp_units u', 'u.id = p.unit_id', 'LEFT')->join('erp_accounts a', 'a.id = erp_sales_invoice_lines.account_id', 'LEFT')
            ->join('erp_taxes t', 't.id = erp_sales_invoice_lines.tax_id', 'LEFT')->where('erp_sales_invoice_lines.invoice_id', $id)->orderBy('erp_sales_invoice_lines.position', 'ASC')->get() ?: [];
    }
}
