<?php

declare(strict_types=1);

namespace App\Modules\ErpSales\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Money;
use App\Modules\ErpSales\Orders;
use Core\Database\Connection;
use Core\Model;

class OrdersController extends SalesController
{
    public function index(): void
    {
        $this->requirePermission('erp.sales.view');
        $status = isset(Orders::STATUSES[$this->query('status')]) ? $this->query('status') : '';
        $search = $this->query('search');
        $query  = function (string $status) use ($search): Model {
            $query = $this->db('erp_sales_orders')->join('erp_contacts c', 'c.id = erp_sales_orders.customer_id', 'INNER');
            if ($status !== '') {
                $query->where('erp_sales_orders.status', $status);
            }

            return $search === '' ? $query : $query->whereRaw("CONCAT_WS(' ', erp_sales_orders.number, erp_sales_orders.quote_number, erp_sales_orders.reference, c.name) ILIKE :search", [':search' => self::like($search)]);
        };
        $counts = [];
        foreach (['', ...array_keys(Orders::STATUSES)] as $key) {
            $counts[$key] = (int) $query($key)->totalRows();
        }
        $pager = $this->pager($counts[$status], self::PER_PAGE);

        $this->adminRender('modules/erp-sales/admin/orders', [
            'orders' => $query($status)->select('erp_sales_orders.*, c.name AS customer')->orderBy('erp_sales_orders.order_date', 'DESC')->orderBy('erp_sales_orders.created_at', 'DESC')
                ->limitOffset(self::PER_PAGE, $pager['offset'])->get() ?: [],
            'status' => $status, 'search' => $search, 'counts' => $counts,
        ] + $pager, 'Quotes and Orders', 'erp-sales.dashboard');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.sales.view');
        $order = $this->order($id);
        $lines = Orders::lines((new Model('erp_sales_orders'))->db, $id);
        $open  = static fn(string $field): bool => array_filter($lines, static fn(array $l): bool => ($field === 'invoiced_quantity' ? !Money::isZero($l['net']) : $l['is_stock']) && Money::cmp($l[$field], $l['quantity']) < 0) !== [];

        $this->adminRender('modules/erp-sales/admin/order', [
            'order' => $order, 'lines' => $lines, 'toDeliver' => $open('delivered_quantity'), 'toInvoice' => $open('invoiced_quantity'),
            'delivered' => array_filter($lines, static fn(array $l): bool => !Money::isZero($l['delivered_quantity'])) !== [], 'invoiced' => array_filter($lines, static fn(array $l): bool => !Money::isZero($l['invoiced_quantity'])) !== [],
            'deliveries' => $this->db('erp_sales_deliveries')->where('order_id', $id)->orderBy('delivery_date', 'ASC')->orderBy('created_at', 'ASC')->get() ?: [],
            'invoices'    => $this->db('erp_sales_invoices')->where('order_id', $id)->orderBy('invoice_date', 'ASC')->orderBy('created_at', 'ASC')->get() ?: [],
        ], $order['number'] ?? $order['quote_number'] ?? 'Draft', 'erp-sales.dashboard');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('erp.sales.orders');
        if ($id !== '') {
            $this->find('erp_sales_orders', $id);
        }
        $order = $id === '' ? ['order_date' => date('Y-m-d')] : $this->order($id);
        $lines = $id === '' ? [] : Orders::lines((new Model('erp_sales_orders'))->db, $id);
        $this->renderPartial('modules/erp-sales/admin/_order_form', [
            'order' => $order, 'lines' => $lines, 'company' => Company::current(), 'action' => $this->baseUrl . self::URL . '/orders/' . ($id === '' ? 'store' : "{$id}/update"),
        ] + $this->choices($lines));
    }

    public function store(string $id = ''): void
    {
        $this->act('erp.sales.orders', 'erp.sales.draft', function (Connection $db) use ($id): array {
            $id = Orders::saveDraft($db, $id === '' ? null : $id, [
                'customer_id' => $this->text('customer_id'), 'order_date' => $this->text('date'), 'valid_until' => $this->text('valid_until'), 'expected_on' => $this->text('expected_on'), 'warehouse_id' => $this->text('warehouse_id'),
                'reference' => $this->text('reference', 100), 'note' => $this->text('note', 1000),
            ], $this->documentLines());

            return ['message' => 'Draft saved. Send it as a quote, or confirm it as an order.', 'id' => $id, 'redirect' => Orders::url($id)];
        });
    }

    public function change(string $id, string $step): void
    {
        $this->act('erp.sales.orders', "erp.sales.{$step}", static function (Connection $db) use ($id, $step): array {
            if ($step === 'submit') {
                return Orders::submit($db, $id, Auth::id(), Auth::can('erp.sales.credit'))
                    ? ['message' => 'The order is confirmed.', 'id' => $id, 'after' => static fn() => Orders::announce($id)] : ['message' => 'The order now waits for approval.', 'id' => $id];
            }
            [$work, $message] = [
                'quote'  => [Orders::quote(...), 'The quote is ready to be sent.'], 'decline' => [Orders::decline(...), 'The quote is marked as declined.'],
                'draft'  => [Orders::toDraft(...), 'It can be changed again.'], 'cancel' => [Orders::cancel(...), 'It is cancelled.'], 'close' => [Orders::close(...), 'The order is closed.'],
                'reopen' => [Orders::reopen(...), 'The order is open again.'], 'delete' => [Orders::deleteDraft(...), 'Draft deleted.'],
            ][$step];
            $work($db, $id);

            return ['message' => $message, 'id' => $id] + ($step === 'delete' ? ['redirect' => self::URL] : []);
        });
    }

    public function print(string $id): void
    {
        $this->requirePermission('erp.sales.view');
        $order  = $this->order($id);
        $totals = ['Net' => Money::format($order['net'])];
        foreach (json_decode($order['taxes'], true) as $tax) {
            $totals["{$tax['name']} {$tax['rate']}"] = Money::format($tax['amount']);
        }
        $isQuote = $order['number'] === null;
        $date    = static fn(?string $value): string => $value === null ? '' : date('M j, Y', (int) strtotime($value));

        $this->printDocument([
            'title' => $isQuote ? 'Quote' : 'Order Confirmation', 'number' => $order['number'] ?? $order['quote_number'] ?? '', 'mark' => in_array($order['status'], ['quoted', 'confirmed', 'closed'], true) ? '' : Orders::STATUSES[$order['status']],
            'party_label' => 'Customer', 'party' => $order['customer_name'] ?: $order['customer'], 'party_address' => $order['customer_address'],
            'facts' => ['Date' => $date($order['order_date']), 'Valid until' => $isQuote ? $date($order['valid_until']) : '', 'Delivery' => $date($order['expected_on']), 'Your reference' => $order['reference'], 'Quote' => $isQuote ? '' : (string) $order['quote_number']],
            'columns' => ['Description' => false, 'Quantity' => true, 'Price' => true, 'Discount' => true, 'Amount' => true],
            'rows' => array_map(static fn(array $l): array => [
                $l['description'], trim(Money::plain($l['quantity']) . " {$l['unit']}"), Money::format($l['unit_price']), Money::isZero($l['discount']) ? '' : Money::plain($l['discount']) . '%', Money::format($l['net']),
            ], array_values(Orders::lines((new Model('erp_sales_orders'))->db, $id))),
            'totals' => $totals + ['Total' => Money::withSymbol($order['total'])], 'note' => $order['note'], 'signatures' => $isQuote ? ['Offered by', 'Accepted by'] : [],
        ]);
    }

    private function order(string $id): array
    {
        return $this->db('erp_sales_orders')->select('erp_sales_orders.*, c.name AS customer, w.name AS warehouse')
            ->join('erp_contacts c', 'c.id = erp_sales_orders.customer_id', 'INNER')->join('erp_warehouses w', 'w.id = erp_sales_orders.warehouse_id', 'INNER')
            ->where('erp_sales_orders.id', $id)->get(1) ?: $this->missing('');
    }
}
