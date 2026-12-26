<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Booking;
use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Tx;
use App\Modules\ErpInventory\Stock;
use Core\Database\Connection;
use Core\Model;

/** Goods that arrive for an order, and goods that go back to the supplier. Both are posted at once. */
final class Receipts
{
    public const SEQUENCE = ['receipt' => 'purchase-receipt', 'return' => 'purchase-return'];

    public const KINDS = ['receipt' => 'Goods receipt', 'return' => 'Return to supplier'];

    /**
     * @param string $kind "receipt" or "return"
     * @param array{date: string, warehouse_id: string, reference?: string, note?: string} $data
     * @param array<string, string> $quantities Order line id => quantity; zero is left out
     * @return string Its id
     * @throws \DomainException The message is meant for the user
     */
    public static function post(Connection $db, string $kind, string $orderId, array $data, array $quantities): string
    {
        $order      = Orders::lock($db, $orderId, 'confirmed');
        $lines      = Orders::lines($db, $orderId);
        $isReturn   = $kind === 'return';
        $quantities = array_filter($quantities, static fn(string $quantity): bool => !Money::isZero($quantity));
        if ($quantities === []) {
            throw new \DomainException('Enter at least one quantity.');
        }
        Period::assertOpen($db, $data['date']);
        $warehouse = Orders::warehouse($db, $data['warehouse_id']);
        $number    = Sequence::next($db, self::SEQUENCE[$kind], $data['date']);
        $id        = (string) Model::on($db, 'erp_purchase_receipts')->save([
            'number' => $number, 'kind' => $kind, 'order_id' => $orderId, 'receipt_date' => $data['date'], 'warehouse_id' => $warehouse,
            'reference' => $data['reference'] ?? '', 'note' => $data['note'] ?? '', 'status' => 'posted',
        ]);

        $moves  = [];
        $values = '0';
        foreach ($quantities as $lineId => $quantity) {
            $line = $lines[$lineId] ?? null;
            if (!$line || !$line['is_stock']) {
                throw new \DomainException('This line does not belong to the order.');
            }
            $most = $isReturn ? $line['received_quantity'] : Money::sub($line['quantity'], $line['received_quantity']);
            if (Money::cmp($quantity, '0') < 0 || Money::cmp($quantity, $most) > 0) {
                throw new \DomainException("\"{$line['description']}\": at most " . Money::plain($most) . ($isReturn ? ' can go back.' : ' is still to come.'));
            }
            $received = $isReturn ? Money::sub($line['received_quantity'], $quantity) : Money::add($line['received_quantity'], $quantity);
            $share    = Orders::share($line, $received);
            $value    = $isReturn ? Money::sub($line['received_value'], $share) : Money::sub($share, $line['received_value']);
            $values   = Money::add($values, $value);
            Model::on($db, 'erp_purchase_order_lines')->where('id', $lineId)->update(['received_quantity' => $received, 'received_value' => $share]);
            Model::on($db, 'erp_purchase_receipt_lines')->save(['receipt_id' => $id, 'order_line_id' => $lineId, 'quantity' => $quantity, 'value' => $value]);
            $moves[] = ['product_id' => $line['product_id'], 'warehouse_id' => $warehouse, 'quantity' => $isReturn ? "-{$quantity}" : $quantity, 'value' => $value];
        }

        $entry = ['date' => $data['date'], 'source_type' => self::SEQUENCE[$kind], 'source_id' => $id, 'kind' => 'entry', 'reference' => $number,
            'source_url' => "/admin/erp/purchasing/receipts/{$id}", 'description' => self::KINDS[$kind] . " {$order['number']}, {$order['supplier_name']}"];
        $moved = Money::add('0', ...Stock::move($db, $entry, $moves, true));
        // Returned goods leave at their average cost; the supplier owes what was agreed for them
        $journal = Booking::post($db, $entry, [
            [Accounts::forRole($db, 'inventory'), $moved], [Accounts::forRole($db, 'goods_received'), $isReturn ? $values : Money::sub('0', $values)],
            [Accounts::forRole($db, 'price_variance'), $isReturn ? Money::sub(Money::sub('0', $moved), $values) : '0'],
        ]);
        Model::on($db, 'erp_purchase_receipts')->where('id', $id)->update(['journal_id' => $journal]);

        return $id;
    }

    public static function reverse(Connection $db, string $id, string $date, string $reason): void
    {
        Tx::require($db);
        $receipt = Model::on($db, 'erp_purchase_receipts')->where('id', $id)->get(1) ?: throw new \DomainException('This receipt no longer exists.');
        Orders::lock($db, $receipt['order_id'], 'confirmed');
        Tx::advance($db, 'erp_purchase_receipts', $id, 'posted', 'reversed', ['reversed_on' => $date, 'reversal_reason' => $reason]);
        Booking::checkReversal($receipt['receipt_date'], $date, $reason);

        $isReturn = $receipt['kind'] === 'return';
        $lines    = Orders::lines($db, $receipt['order_id']);
        foreach (Model::on($db, 'erp_purchase_receipt_lines')->where('receipt_id', $id)->get() as $row) {
            $line     = $lines[$row['order_line_id']];
            $received = $isReturn ? Money::add($line['received_quantity'], $row['quantity']) : Money::sub($line['received_quantity'], $row['quantity']);
            if (Money::cmp($received, '0') < 0 || Money::cmp($received, $line['quantity']) > 0) {
                throw new \DomainException("\"{$line['description']}\" was " . ($isReturn ? 'delivered again' : 'returned') . ' in the meantime. Reverse that first.');
            }
            Model::on($db, 'erp_purchase_order_lines')->where('id', $line['id'])->update([
                'received_quantity' => $received, 'received_value' => $isReturn ? Money::add($line['received_value'], $row['value']) : Money::sub($line['received_value'], $row['value']),
            ]);
        }
        Stock::reverse($db, self::SEQUENCE[$receipt['kind']], $id, 'entry', $date, "Reversal of {$receipt['number']}: {$reason}");
        if ($receipt['journal_id'] !== null) {
            Ledger::reverse($db, $receipt['journal_id'], $date, $reason);
        }
    }
}
