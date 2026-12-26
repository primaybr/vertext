<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Money;
use App\Modules\ErpPurchasing\Orders;
use Core\Database\Connection;
use Core\Model;

class OrdersController extends PurchasingController
{
    public function index(): void
    {
        $this->requirePermission('erp.purchasing.view');
        $status = isset(Orders::STATUSES[$this->query('status')]) ? $this->query('status') : '';
        $search = $this->query('search');
        $query  = function (string $status) use ($search): Model {
            $query = $this->db('erp_purchase_orders')->join('erp_contacts c', 'c.id = erp_purchase_orders.supplier_id', 'INNER');
            if ($status !== '') {
                $query->where('erp_purchase_orders.status', $status);
            }

            return $search === '' ? $query : $query->whereRaw("CONCAT_WS(' ', erp_purchase_orders.number, erp_purchase_orders.reference, c.name) ILIKE :search", [':search' => self::like($search)]);
        };
        $counts = [];
        foreach (['', ...array_keys(Orders::STATUSES)] as $key) {
            $counts[$key] = (int) $query($key)->totalRows();
        }
        $pager = $this->pager($counts[$status], self::PER_PAGE);

        $this->adminRender('modules/erp-purchasing/admin/orders', [
            'orders' => $query($status)->select('erp_purchase_orders.*, c.name AS supplier')->orderBy('erp_purchase_orders.order_date', 'DESC')->orderBy('erp_purchase_orders.created_at', 'DESC')
                ->limitOffset(self::PER_PAGE, $pager['offset'])->get() ?: [],
            'status' => $status, 'search' => $search, 'counts' => $counts,
        ] + $pager, 'Purchase Orders', 'erp-purchasing.dashboard');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.purchasing.view');
        $order = $this->order($id);
        $lines = Orders::lines((new Model('erp_purchase_orders'))->db, $id);
        $open  = static fn(string $field): bool => array_filter($lines, static fn(array $l): bool => ($field === 'billed_quantity' ? !Money::isZero($l['net']) : $l['is_stock']) && Money::cmp($l[$field], $l['quantity']) < 0) !== [];

        $this->adminRender('modules/erp-purchasing/admin/order', [
            'order' => $order, 'lines' => $lines, 'toReceive' => $open('received_quantity'), 'toBill' => $open('billed_quantity'),
            'received' => array_filter($lines, static fn(array $l): bool => !Money::isZero($l['received_quantity'])) !== [], 'billed' => array_filter($lines, static fn(array $l): bool => !Money::isZero($l['billed_quantity'])) !== [],
            'receipts' => $this->db('erp_purchase_receipts')->where('order_id', $id)->orderBy('receipt_date', 'ASC')->orderBy('created_at', 'ASC')->get() ?: [],
            'bills'    => $this->db('erp_purchase_bills')->where('order_id', $id)->orderBy('bill_date', 'ASC')->orderBy('created_at', 'ASC')->get() ?: [],
        ], $order['number'] ?? 'Draft Order', 'erp-purchasing.dashboard');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('erp.purchasing.orders');
        if ($id !== '') {
            $this->find('erp_purchase_orders', $id);
        }
        $order = $id === '' ? ['order_date' => date('Y-m-d')] : $this->order($id);
        $lines = $id === '' ? [] : Orders::lines((new Model('erp_purchase_orders'))->db, $id);
        $this->renderPartial('modules/erp-purchasing/admin/_order_form', [
            'order' => $order, 'lines' => $lines, 'company' => Company::current(), 'action' => $this->baseUrl . self::URL . '/orders/' . ($id === '' ? 'store' : "{$id}/update"),
        ] + $this->choices($lines));
    }

    public function store(string $id = ''): void
    {
        $this->act('erp.purchasing.orders', 'erp.purchase.draft', function (Connection $db) use ($id): array {
            $id = Orders::saveDraft($db, $id === '' ? null : $id, [
                'supplier_id' => $this->text('supplier_id'), 'order_date' => $this->text('date'), 'expected_on' => $this->text('expected_on'), 'warehouse_id' => $this->text('warehouse_id'),
                'reference' => $this->text('reference', 100), 'note' => $this->text('note', 1000),
            ], $this->documentLines());

            return ['message' => 'Draft saved. Confirm it to give it a number.', 'id' => $id, 'redirect' => Orders::url($id)];
        });
    }

    public function change(string $id, string $step): void
    {
        $this->act('erp.purchasing.orders', "erp.purchase.{$step}", static function (Connection $db) use ($id, $step): array {
            if ($step === 'submit') {
                return Orders::submit($db, $id, Auth::id())
                    ? ['message' => 'The order is confirmed.', 'id' => $id, 'after' => static fn() => Orders::announce($id)] : ['message' => 'The order now waits for approval.', 'id' => $id];
            }
            [$work, $message] = [
                'draft'  => [Orders::toDraft(...), 'The order can be changed again.'], 'cancel' => [Orders::cancel(...), 'The order is cancelled.'], 'close' => [Orders::close(...), 'The order is closed.'],
                'reopen' => [Orders::reopen(...), 'The order is open again.'], 'delete' => [Orders::deleteDraft(...), 'Draft deleted.'],
            ][$step];
            $work($db, $id);

            return ['message' => $message, 'id' => $id] + ($step === 'delete' ? ['redirect' => self::URL] : []);
        });
    }

    public function print(string $id): void
    {
        $this->requirePermission('erp.purchasing.view');
        $order  = $this->order($id);
        $totals = ['Net' => Money::format($order['net'])];
        foreach (json_decode($order['taxes'], true) as $tax) {
            $totals["{$tax['name']} {$tax['rate']}"] = Money::format($tax['amount']);
        }
        $date = static fn(?string $value): string => $value === null ? '' : date('M j, Y', (int) strtotime($value));

        $this->printDocument([
            'title' => 'Purchase Order', 'number' => $order['number'] ?? '', 'mark' => in_array($order['status'], ['confirmed', 'closed'], true) ? '' : Orders::STATUSES[$order['status']],
            'party_label' => 'Supplier', 'party' => $order['supplier_name'] ?: $order['supplier'], 'party_address' => $order['supplier_address'],
            'facts' => ['Date' => $date($order['order_date']), 'Expected' => $date($order['expected_on']), 'Your reference' => $order['reference'], 'Deliver to' => trim("{$order['warehouse']}\n{$order['warehouse_address']}")],
            'columns' => ['Description' => false, 'Quantity' => true, 'Price' => true, 'Discount' => true, 'Amount' => true],
            'rows' => array_map(static fn(array $l): array => [
                $l['description'], trim(Money::plain($l['quantity']) . " {$l['unit']}"), Money::format($l['unit_price']), Money::isZero($l['discount']) ? '' : Money::plain($l['discount']) . '%', Money::format($l['net']),
            ], array_values(Orders::lines((new Model('erp_purchase_orders'))->db, $id))),
            'totals' => $totals + ['Total' => Money::withSymbol($order['total'])], 'note' => $order['note'], 'signatures' => ['Ordered by', 'Supplier'],
        ]);
    }

    private function order(string $id): array
    {
        return $this->db('erp_purchase_orders')->select('erp_purchase_orders.*, c.name AS supplier, w.name AS warehouse, w.address AS warehouse_address')
            ->join('erp_contacts c', 'c.id = erp_purchase_orders.supplier_id', 'INNER')->join('erp_warehouses w', 'w.id = erp_purchase_orders.warehouse_id', 'INNER')
            ->where('erp_purchase_orders.id', $id)->get(1) ?: $this->missing('');
    }
}
