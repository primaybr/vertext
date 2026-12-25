<?php

declare(strict_types=1);

namespace App\Modules\ErpSales\Controllers\Admin;

use App\Modules\ErpCore\Money;
use App\Modules\ErpInventory\Stock;
use App\Modules\ErpSales\Orders;
use App\Modules\ErpSales\Deliveries;
use Core\Database\Connection;
use Core\Model;

/** Deliveries and returns from customers. */
class DeliveriesController extends SalesController
{
    public function index(): void
    {
        $this->requirePermission('erp.sales.view');
        $search = $this->query('search');
        $query  = function () use ($search): Model {
            $query = $this->db('erp_sales_deliveries')->join('erp_sales_orders o', 'o.id = erp_sales_deliveries.order_id', 'INNER')->join('erp_warehouses w', 'w.id = erp_sales_deliveries.warehouse_id', 'INNER');

            return $search === '' ? $query : $query->whereRaw("CONCAT_WS(' ', erp_sales_deliveries.number, erp_sales_deliveries.reference, o.number, o.customer_name) ILIKE :search", [':search' => self::like($search)]);
        };
        $pager = $this->pager((int) $query()->totalRows(), self::PER_PAGE);

        $this->adminRender('modules/erp-sales/admin/deliveries', [
            'deliveries' => $query()->select('erp_sales_deliveries.*, o.number AS order_number, o.customer_name, w.name AS warehouse')->orderBy('erp_sales_deliveries.delivery_date', 'DESC')
                ->orderBy('erp_sales_deliveries.created_at', 'DESC')->limitOffset(self::PER_PAGE, $pager['offset'])->get() ?: [],
            'search' => $search,
        ] + $pager, 'Deliveries', 'erp-sales.deliveries');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.sales.view');
        $delivery = $this->delivery($id);

        $this->adminRender('modules/erp-sales/admin/delivery', [
            'delivery' => $delivery, 'journalUrl' => $this->journalUrl($delivery['journal_id']),
            'lines' => $this->lines($id),
        ], $delivery['number'], 'erp-sales.deliveries');
    }

    public function print(string $id): void
    {
        $this->requirePermission('erp.sales.view');
        $delivery = $this->delivery($id);
        $this->printDocument([
            'title' => $delivery['kind'] === 'return' ? 'Goods Returned' : 'Delivery Note', 'number' => $delivery['number'], 'mark' => $delivery['status'] === 'reversed' ? 'Reversed' : '',
            'party_label' => $delivery['kind'] === 'return' ? 'From' : 'Deliver to', 'party' => $delivery['customer_name'], 'party_address' => $delivery['delivery_address'],
            'facts' => ['Date' => date('M j, Y', (int) strtotime($delivery['delivery_date'])), 'Order' => $delivery['order_number'], 'Your reference' => $delivery['order_reference'], 'Our reference' => $delivery['reference']],
            'columns' => ['Code' => false, 'Description' => false, 'Quantity' => true],
            'rows' => array_map(static fn(array $l): array => [$l['code'], $l['description'], Money::plain($l['quantity']) . " {$l['unit']}"], $this->lines($id)),
            'totals' => [], 'note' => $delivery['note'], 'signatures' => ['Handed over by', 'Received by'],
        ]);
    }

    public function form(string $orderId, string $kind): void
    {
        $this->requirePermission('erp.sales.deliver');
        $order = $this->find('erp_sales_orders', $orderId);
        $db    = (new Model('erp_sales_orders'))->db;
        $lines = [];
        foreach (Orders::lines($db, $orderId) as $line) {
            $line['most'] = $kind === 'return' ? $line['delivered_quantity'] : Money::sub($line['quantity'], $line['delivered_quantity']);
            if ($line['is_stock'] && !Money::isZero($line['most'])) {
                $line['on_hand'] = Stock::onHand($db, $line['product_id'], $order['warehouse_id']);
                $lines[] = $line;
            }
        }
        $this->renderPartial('modules/erp-sales/admin/_delivery_form', [
            'order' => $order, 'kind' => $kind, 'lines' => $lines, 'warehouses' => $this->choices()['warehouses'], 'action' => $this->baseUrl . self::URL . "/orders/{$orderId}/{$kind}",
        ]);
    }

    public function store(string $orderId, string $kind): void
    {
        $this->act('erp.sales.deliver', "erp.sales.{$kind}", function (Connection $db) use ($orderId, $kind): array {
            $quantities = [];
            foreach ($this->rows(['order_line_id', 'quantity']) as $row) {
                $quantities[$row['order_line_id']] = $row['quantity'] === '' ? '0' : Money::parse($row['quantity']);
            }
            $id = Deliveries::post($db, $kind, $orderId, [
                'date' => $this->text('date'), 'warehouse_id' => $this->text('warehouse_id'), 'reference' => $this->text('reference', 100), 'note' => $this->text('note'),
            ], $quantities);

            return ['message' => $kind === 'return' ? 'The goods are in stock again.' : 'The goods left the stock.', 'id' => $id, 'details' => ['order_id' => $orderId], 'redirect' => Orders::url($orderId)];
        });
    }

    public function reversal(string $id): void
    {
        $this->requirePermission('erp.sales.deliver');
        $this->askReversal('This takes back the change in stock and in the books. The order shows these goods as before.', $this->find('erp_sales_deliveries', $id)['delivery_date'], self::URL . "/deliveries/{$id}/reverse");
    }

    public function reverse(string $id): void
    {
        $this->act('erp.sales.deliver', 'erp.sales.delivery-reverse', function (Connection $db) use ($id): array {
            $reason = $this->text('reason', 150);
            Deliveries::reverse($db, $id, $this->text('date'), $reason);

            return ['message' => 'The document is reversed.', 'id' => $id, 'details' => ['reason' => $reason], 'redirect' => self::URL . "/deliveries/{$id}"];
        });
    }

    private function delivery(string $id): array
    {
        return $this->db('erp_sales_deliveries')->select('erp_sales_deliveries.*, o.number AS order_number, o.customer_name, o.delivery_address, o.reference AS order_reference, w.name AS warehouse')
            ->join('erp_sales_orders o', 'o.id = erp_sales_deliveries.order_id', 'INNER')->join('erp_warehouses w', 'w.id = erp_sales_deliveries.warehouse_id', 'INNER')
            ->where('erp_sales_deliveries.id', $id)->get(1) ?: $this->missing('/deliveries');
    }

    private function lines(string $id): array
    {
        return $this->db('erp_sales_delivery_lines')->select('erp_sales_delivery_lines.*, l.description, l.product_id, p.code, u.code AS unit')
            ->join('erp_sales_order_lines l', 'l.id = erp_sales_delivery_lines.order_line_id', 'INNER')->join('erp_products p', 'p.id = l.product_id', 'INNER')->join('erp_units u', 'u.id = p.unit_id', 'INNER')
            ->where('erp_sales_delivery_lines.delivery_id', $id)->orderBy('l.position', 'ASC')->get() ?: [];
    }
}
