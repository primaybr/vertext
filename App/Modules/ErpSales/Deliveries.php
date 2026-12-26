<?php

declare(strict_types=1);

namespace App\Modules\ErpSales;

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

/** Goods that leave for a customer, and goods that come back. Both are posted at once. */
final class Deliveries
{
    public const SEQUENCE = ['delivery' => 'sales-delivery', 'return' => 'sales-return'];

    public const KINDS = ['delivery' => 'Delivery', 'return' => 'Return from customer'];

    /**
     * @param string $kind "delivery" or "return"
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

        $moves = [];
        foreach ($quantities as $lineId => $quantity) {
            $line = $lines[$lineId] ?? null;
            if (!$line || !$line['is_stock']) {
                throw new \DomainException('This line does not belong to the order.');
            }
            $most = $isReturn ? $line['delivered_quantity'] : Money::sub($line['quantity'], $line['delivered_quantity']);
            if (Money::cmp($quantity, '0') < 0 || Money::cmp($quantity, $most) > 0) {
                throw new \DomainException("\"{$line['description']}\": at most " . Money::plain($most) . ($isReturn ? ' can come back.' : ' is still to be delivered.'));
            }
            // Returned goods come back at what they cost when they left
            $value   = !$isReturn ? null : (Money::cmp($quantity, $most) === 0 ? $line['delivered_cost'] : Money::toCurrency(Money::div(Money::mul($line['delivered_cost'], $quantity, 8), $most, 8)));
            $moves[] = ['product_id' => $line['product_id'], 'warehouse_id' => $warehouse, 'quantity' => $isReturn ? $quantity : "-{$quantity}", 'value' => $value];
        }

        $number = Sequence::next($db, self::SEQUENCE[$kind], $data['date']);
        $id     = (string) Model::on($db, 'erp_sales_deliveries')->save([
            'number' => $number, 'kind' => $kind, 'order_id' => $orderId, 'delivery_date' => $data['date'], 'warehouse_id' => $warehouse,
            'reference' => $data['reference'] ?? '', 'note' => $data['note'] ?? '', 'status' => 'posted',
        ]);
        $entry  = ['date' => $data['date'], 'source_type' => self::SEQUENCE[$kind], 'source_id' => $id, 'kind' => 'entry', 'reference' => $number,
            'source_url' => "/admin/erp/sales/deliveries/{$id}", 'description' => self::KINDS[$kind] . " {$order['number']}, {$order['customer_name']}"];
        $values = Stock::move($db, $entry, $moves, true);
        foreach (array_keys($quantities) as $i => $lineId) {
            self::count($db, $lines[$lineId], $isReturn ? "-{$quantities[$lineId]}" : $quantities[$lineId], Money::sub('0', $values[$i]));
            Model::on($db, 'erp_sales_delivery_lines')->save(['delivery_id' => $id, 'order_line_id' => $lineId, 'quantity' => $quantities[$lineId], 'cost' => ltrim($values[$i], '-')]);
        }
        $moved   = Money::add('0', ...$values);
        $journal = Booking::post($db, $entry, [[Accounts::forRole($db, 'cogs'), Money::sub('0', $moved)], [Accounts::forRole($db, 'inventory'), $moved]]);
        if ($journal !== null) {
            Model::on($db, 'erp_sales_deliveries')->where('id', $id)->update(['journal_id' => $journal]);
        }

        return $id;
    }

    public static function reverse(Connection $db, string $id, string $date, string $reason): void
    {
        Tx::require($db);
        $delivery = Model::on($db, 'erp_sales_deliveries')->where('id', $id)->get(1) ?: throw new \DomainException('This delivery no longer exists.');
        Orders::lock($db, $delivery['order_id'], 'confirmed');
        Tx::advance($db, 'erp_sales_deliveries', $id, 'posted', 'reversed', ['reversed_on' => $date, 'reversal_reason' => $reason]);
        Booking::checkReversal($delivery['delivery_date'], $date, $reason);

        $isReturn = $delivery['kind'] === 'return';
        $lines    = Orders::lines($db, $delivery['order_id']);
        foreach (Model::on($db, 'erp_sales_delivery_lines')->where('delivery_id', $id)->get() as $row) {
            self::count($db, $lines[$row['order_line_id']], $isReturn ? $row['quantity'] : "-{$row['quantity']}", $isReturn ? $row['cost'] : "-{$row['cost']}");
        }
        Stock::reverse($db, self::SEQUENCE[$delivery['kind']], $id, 'entry', $date, "Reversal of {$delivery['number']}: {$reason}");
        if ($delivery['journal_id'] !== null) {
            Ledger::reverse($db, $delivery['journal_id'], $date, $reason);
        }
    }

    /** Change what a line of the order shows as delivered, and what that cost. */
    private static function count(Connection $db, array $line, string $quantity, string $cost): void
    {
        $delivered = Money::add($line['delivered_quantity'], $quantity);
        $total     = Money::add($line['delivered_cost'], $cost);
        // Without this check, reversing one of several deliveries after a return could leave a cost for goods that are not out
        if (Money::cmp($delivered, '0') < 0 || Money::cmp($delivered, $line['quantity']) > 0 || Money::cmp($total, '0') < 0 || (Money::isZero($delivered) && !Money::isZero($total))) {
            throw new \DomainException("\"{$line['description']}\" was delivered or returned again in the meantime. Reverse that first.");
        }
        Model::on($db, 'erp_sales_order_lines')->where('id', $line['id'])->update(['delivered_quantity' => $delivered, 'delivered_cost' => $total]);
    }
}
