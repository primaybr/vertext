<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing\Controllers\Admin;

use App\Modules\ErpCore\Money;
use App\Modules\ErpPurchasing\Orders;
use App\Modules\ErpPurchasing\Receipts;
use Core\Database\Connection;
use Core\Model;

/** Goods receipts and returns to suppliers. */
class ReceiptsController extends PurchasingController
{
    public function index(): void
    {
        $this->requirePermission('erp.purchasing.view');
        $search = $this->query('search');
        $query  = function () use ($search): Model {
            $query = $this->db('erp_purchase_receipts')->join('erp_purchase_orders o', 'o.id = erp_purchase_receipts.order_id', 'INNER')->join('erp_warehouses w', 'w.id = erp_purchase_receipts.warehouse_id', 'INNER');

            return $search === '' ? $query : $query->whereRaw("CONCAT_WS(' ', erp_purchase_receipts.number, erp_purchase_receipts.reference, o.number, o.supplier_name) ILIKE :search", [':search' => self::like($search)]);
        };
        $pager = $this->pager((int) $query()->totalRows(), self::PER_PAGE);

        $this->adminRender('modules/erp-purchasing/admin/receipts', [
            'receipts' => $query()->select('erp_purchase_receipts.*, o.number AS order_number, o.supplier_name, w.name AS warehouse')->orderBy('erp_purchase_receipts.receipt_date', 'DESC')
                ->orderBy('erp_purchase_receipts.created_at', 'DESC')->limitOffset(self::PER_PAGE, $pager['offset'])->get() ?: [],
            'search' => $search,
        ] + $pager, 'Goods Receipts', 'erp-purchasing.receipts');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.purchasing.view');
        $receipt = $this->db('erp_purchase_receipts')->select('erp_purchase_receipts.*, o.number AS order_number, o.supplier_name, w.name AS warehouse')
            ->join('erp_purchase_orders o', 'o.id = erp_purchase_receipts.order_id', 'INNER')->join('erp_warehouses w', 'w.id = erp_purchase_receipts.warehouse_id', 'INNER')
            ->where('erp_purchase_receipts.id', $id)->get(1) ?: $this->missing('/receipts');

        $this->adminRender('modules/erp-purchasing/admin/receipt', [
            'receipt' => $receipt, 'journalUrl' => $this->journalUrl($receipt['journal_id']),
            'lines' => $this->db('erp_purchase_receipt_lines')->select('erp_purchase_receipt_lines.*, l.description, l.product_id, p.code, u.code AS unit')
                ->join('erp_purchase_order_lines l', 'l.id = erp_purchase_receipt_lines.order_line_id', 'INNER')->join('erp_products p', 'p.id = l.product_id', 'INNER')->join('erp_units u', 'u.id = p.unit_id', 'INNER')
                ->where('erp_purchase_receipt_lines.receipt_id', $id)->orderBy('l.position', 'ASC')->get() ?: [],
        ], $receipt['number'], 'erp-purchasing.receipts');
    }

    public function form(string $orderId, string $kind): void
    {
        $this->requirePermission('erp.purchasing.receive');
        $order = $this->find('erp_purchase_orders', $orderId);
        $lines = [];
        foreach (Orders::lines((new Model('erp_purchase_orders'))->db, $orderId) as $line) {
            $line['most'] = $kind === 'return' ? $line['received_quantity'] : Money::sub($line['quantity'], $line['received_quantity']);
            if ($line['is_stock'] && !Money::isZero($line['most'])) {
                $lines[] = $line;
            }
        }
        $this->renderPartial('modules/erp-purchasing/admin/_receipt_form', [
            'order' => $order, 'kind' => $kind, 'lines' => $lines, 'warehouses' => $this->choices()['warehouses'], 'action' => $this->baseUrl . self::URL . "/orders/{$orderId}/{$kind}",
        ]);
    }

    public function store(string $orderId, string $kind): void
    {
        $this->act('erp.purchasing.receive', "erp.purchase.{$kind}", function (Connection $db) use ($orderId, $kind): array {
            $quantities = [];
            foreach ($this->rows(['order_line_id', 'quantity']) as $row) {
                $quantities[$row['order_line_id']] = $row['quantity'] === '' ? '0' : Money::parse($row['quantity']);
            }
            $id = Receipts::post($db, $kind, $orderId, [
                'date' => $this->text('date'), 'warehouse_id' => $this->text('warehouse_id'), 'reference' => $this->text('reference', 100), 'note' => $this->text('note'),
            ], $quantities);

            return ['message' => $kind === 'return' ? 'The goods left the stock.' : 'The goods are in stock.', 'id' => $id, 'details' => ['order_id' => $orderId], 'redirect' => Orders::url($orderId)];
        });
    }

    public function reversal(string $id): void
    {
        $this->requirePermission('erp.purchasing.receive');
        $this->askReversal('This takes back the change in stock and in the books. The order shows these goods as before.', $this->find('erp_purchase_receipts', $id)['receipt_date'], self::URL . "/receipts/{$id}/reverse");
    }

    public function reverse(string $id): void
    {
        $this->act('erp.purchasing.receive', 'erp.purchase.receipt-reverse', function (Connection $db) use ($id): array {
            $reason = $this->text('reason', 150);
            Receipts::reverse($db, $id, $this->text('date'), $reason);

            return ['message' => 'The document is reversed.', 'id' => $id, 'details' => ['reason' => $reason], 'redirect' => self::URL . "/receipts/{$id}"];
        });
    }
}
