<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory;

use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/**
 * The only way to change stock.
 *
 * Every change is a movement that is never altered. What leaves is valued at the average
 * cost at that moment, so the value of the stock always equals what was booked for it:
 * post a journal with the values move() returns, in the same transaction.
 */
final class Stock
{
    /**
     * Move goods in or out.
     *
     * @param array{date: string, source_type: string, source_id: string, kind: string, source_url?: string, reference?: string, description?: string} $entry
     *        One source and kind can move goods once, so a document cannot be processed twice.
     * @param list<array{product_id: string, warehouse_id: string, quantity: string, value?: ?string}> $lines
     *        A negative quantity leaves the warehouse. "value" is what incoming goods cost in total; without it they come in at the average cost.
     * @param bool $orTrashed Whether products in the trash may move too, to finish an order
     * @return list<string> The value of each line, negative for what left
     * @throws \DomainException The message is meant for the user
     */
    public static function move(Connection $db, array $entry, array $lines, bool $orTrashed = false): array
    {
        Tx::require($db);
        Period::assertOpen($db, $entry['date']);
        $products = self::lock($db, array_column($lines, 'product_id'), !$orTrashed);

        $values = [];
        foreach ($lines as $i => $line) {
            $product = &$products[$line['product_id']];
            self::checkQuantity($db, $product['unit_id'], $line['quantity']);
            $isOut = Money::cmp($line['quantity'], '0') < 0;
            if ($isOut) {
                $value = '-' . self::costOf($product, ltrim($line['quantity'], '-'));
            } else {
                $value = Money::toCurrency($line['value'] ?? Money::mul($line['quantity'], self::costPerUnit($product)));
                if (Money::cmp($value, '0') < 0) {
                    throw new \DomainException("The cost of \"{$product['name']}\" cannot be negative.");
                }
            }
            $values[] = self::apply($db, $product, $entry, $line['warehouse_id'], $line['quantity'], Money::add($value), $i + 1);
            unset($product);
        }

        return $values;
    }

    /**
     * Undo the movements of a document at the values they had, so that its journal can be reversed as it is.
     *
     * @throws \DomainException When the goods are gone, or the rest could not have the right value
     */
    public static function reverse(Connection $db, string $sourceType, string $sourceId, string $kind, string $date, string $description): void
    {
        Tx::require($db);
        Period::assertOpen($db, $date);
        $moves    = Model::on($db, 'erp_stock_moves')->where('source_type', $sourceType)->where('source_id', $sourceId)->where('kind', $kind)->orderBy('position', 'DESC')->get() ?: [];
        $products = self::lock($db, array_column($moves, 'product_id'), false);
        foreach ($moves as $i => $move) {
            self::apply($db, $products[$move['product_id']], ['date' => $date, 'kind' => "{$kind}-reversal", 'description' => $description, 'reversal_of' => $move['id']] + $move,
                $move['warehouse_id'], Money::sub('0', $move['quantity']), Money::sub('0', $move['value']), $i + 1);
        }
    }

    /** Quantity in a warehouse. */
    public static function onHand(Connection $db, string $productId, string $warehouseId): string
    {
        return (string) (Model::on($db, 'erp_stock_balances')->withoutTimestamps()->where('product_id', $productId)->where('warehouse_id', $warehouseId)->get(1)['quantity'] ?? '0.0000');
    }

    /**
     * Quantity and value of everything in stock at the end of a day.
     *
     * @return list<array{product_id: string, code: string, name: string, unit: string, quantity: string, value: string}>
     */
    public static function asOf(Connection $db, string $date): array
    {
        $db->query('SELECT p.id AS product_id, p.code, p.name, u.code AS unit, SUM(m.quantity) AS quantity, SUM(m.value) AS value
                    FROM erp_stock_moves m JOIN erp_products p ON p.id = m.product_id JOIN erp_units u ON u.id = p.unit_id
                    WHERE m.move_date <= :date GROUP BY p.id, p.code, p.name, u.code HAVING SUM(m.quantity) <> 0 OR SUM(m.value) <> 0 ORDER BY p.name, p.code');
        $db->arrayBind([':date' => $date]);

        return $db->resultSet() ?: [];
    }

    /** @throws \DomainException When the unit does not allow that many decimals */
    public static function checkQuantity(Connection $db, string $unitId, string $quantity): void
    {
        $unit = Model::on($db, 'erp_units')->where('id', $unitId)->get(1);
        if (Money::cmp($quantity, Money::round($quantity, (int) $unit['decimals'])) !== 0) {
            throw new \DomainException(Money::plain($quantity) . " has more decimals than the unit \"{$unit['name']}\" allows.");
        }
    }

    /**
     * Lock the products, always in the same order, so two documents cannot block each other.
     *
     * @return array<string, array> Product id => product with quantity, value, average_cost and last_move
     */
    public static function lock(Connection $db, array $ids, bool $mustBeUsable = true): array
    {
        Tx::require($db);
        $ids = array_values(array_unique($ids));
        sort($ids);
        if ($ids === []) {
            throw new \DomainException('There is nothing to move.');
        }
        $products = array_column(Model::on($db, 'erp_products')->whereIn(['id' => $ids])->get() ?: [], null, 'id');
        foreach ($ids as $id) {
            $product = $products[$id] ?? null;
            if ($product === null || ($mustBeUsable && $product['deleted_at'] !== null)) {
                throw new \DomainException('A product no longer exists.');
            }
            if ($product['type'] !== 'stock') {
                throw new \DomainException("\"{$product['name']}\" is a service and has no stock.");
            }
            $db->query('INSERT INTO erp_stock_totals (product_id) VALUES (:id) ON CONFLICT DO NOTHING');
            $db->arrayBind([':id' => $id]);
            $db->execute();
            $db->query('SELECT quantity, value, average_cost, last_move FROM erp_stock_totals WHERE product_id = :id FOR UPDATE');
            $db->arrayBind([':id' => $id]);
            $products[$id] = $db->single() + $product;
        }

        return $products;
    }

    /** What $quantity of a product is worth when it leaves. The last piece takes the remaining value with it. */
    private static function costOf(array $product, string $quantity): string
    {
        return Money::cmp($quantity, $product['quantity']) >= 0
            ? $product['value']
            : Money::toCurrency(Money::div(Money::mul($product['value'], $quantity, 8), $product['quantity'], 8));
    }

    /** Cost of a piece that comes in without a price. */
    private static function costPerUnit(array $product): string
    {
        return Money::isZero($product['average_cost']) ? $product['purchase_price'] ?? '0' : $product['average_cost'];
    }

    /** Write one movement and the balances after it. $product is brought up to date. */
    private static function apply(Connection $db, array &$product, array $entry, string $warehouseId, string $quantity, string $value, int $position): string
    {
        if (Money::isZero($quantity)) {
            throw new \DomainException("Enter a quantity for \"{$product['name']}\".");
        }
        $warehouse = Model::on($db, 'erp_warehouses')->where('id', $warehouseId)->get(1) ?: throw new \DomainException('Choose a warehouse.');
        if (!$warehouse['is_active']) {
            throw new \DomainException("The warehouse \"{$warehouse['name']}\" is no longer active.");
        }

        $before = self::onHand($db, $product['id'], $warehouseId);
        $after  = Money::add($before, $quantity);
        if (Money::cmp($after, '0') < 0) {
            throw new \DomainException("Not enough \"{$product['name']}\" in {$warehouse['name']}: " . Money::plain($before) . ' in stock, ' . Money::plain(ltrim($quantity, '-')) . ' needed.');
        }
        $total = Money::add($product['quantity'], $quantity);
        $worth = Money::add($product['value'], $value);
        if (Money::cmp($worth, '0') < 0 || (Money::isZero($total) && !Money::isZero($worth))) {
            throw new \DomainException("The cost of \"{$product['name']}\" has changed since, so this cannot be undone at its old value. Enter a new stock movement instead.");
        }

        $product = ['quantity' => $total, 'value' => $worth, 'last_move' => $product['last_move'] + 1,
            'average_cost' => Money::isZero($total) ? $product['average_cost'] : Money::div($worth, $total)] + $product;
        $db->query('UPDATE erp_stock_totals SET quantity = :quantity, value = :value, average_cost = :cost, last_move = :move WHERE product_id = :id');
        $db->arrayBind([':quantity' => $total, ':value' => $worth, ':cost' => $product['average_cost'], ':move' => $product['last_move'], ':id' => $product['id']]);
        $db->execute();
        if ($product['last_move'] === 1) {
            $db->query('UPDATE erp_products SET has_history = TRUE WHERE id = :id'); // its unit is fixed from now on
            $db->arrayBind([':id' => $product['id']]);
            $db->execute();
        }
        $db->query('INSERT INTO erp_stock_balances (product_id, warehouse_id, quantity) VALUES (:product, :warehouse, :quantity)
                    ON CONFLICT (product_id, warehouse_id) DO UPDATE SET quantity = EXCLUDED.quantity');
        $db->arrayBind([':product' => $product['id'], ':warehouse' => $warehouseId, ':quantity' => $after]);
        $db->execute();
        Model::on($db, 'erp_stock_moves')->save([
            'product_id' => $product['id'], 'warehouse_id' => $warehouseId, 'move_no' => $product['last_move'], 'move_date' => $entry['date'],
            'quantity' => $quantity, 'value' => $value, 'warehouse_quantity' => $after, 'total_quantity' => $total, 'total_value' => $worth,
            'source_type' => $entry['source_type'], 'source_id' => $entry['source_id'], 'kind' => $entry['kind'], 'position' => $position,
            'source_url' => $entry['source_url'] ?? '', 'reference' => $entry['reference'] ?? '', 'description' => mb_substr($entry['description'] ?? '', 0, 255),
            'reversal_of' => $entry['reversal_of'] ?? null,
        ]);

        return $value;
    }
}
