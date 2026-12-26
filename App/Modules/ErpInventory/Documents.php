<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory;

use App\CMS\Auth;
use App\Modules\Catalog\Categories;
use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/** Stock movements entered by hand: goods in, goods out, transfers and counts. */
final class Documents
{
    public const SEQUENCE = 'stock-document';

    /** Kind => [label, title of a new one] */
    public const KINDS = [
        'receipt'  => ['Stock in', 'Stock In'],
        'issue'    => ['Stock out', 'Stock Out'],
        'transfer' => ['Transfer', 'Transfer Between Warehouses'],
        'count'    => ['Count', 'Stock Count'],
    ];

    public const MAX_LINES = 300;

    private const SOURCE = 'stock-document';

    /**
     * Create a draft, or replace the content of one. Its kind stays the same.
     *
     * @param array{kind?: string, date: string, warehouse_id: string, to_warehouse_id?: string, account_id?: string, note?: string} $data
     * @param list<array{product_id: string, quantity: ?string, unit_cost?: ?string, note?: string}> $lines A count may have lines without a quantity: not counted yet
     * @throws \DomainException The message is meant for the user
     */
    public static function saveDraft(Connection $db, ?string $id, array $data, array $lines): string
    {
        Tx::require($db);
        $kind = $id === null ? $data['kind'] : self::lock($db, $id, 'draft')['kind'];
        Period::checkDate($data['date']);
        $row = ['document_date' => $data['date'], 'warehouse_id' => self::warehouse($db, $data['warehouse_id']), 'to_warehouse_id' => null, 'account_id' => null, 'note' => mb_substr($data['note'] ?? '', 0, 255)];
        if ($kind === 'transfer') {
            $row['to_warehouse_id'] = self::warehouse($db, $data['to_warehouse_id'] ?? '');
            if ($row['to_warehouse_id'] === $row['warehouse_id']) {
                throw new \DomainException('Choose two different warehouses.');
            }
        } elseif ($kind !== 'count') {
            $row['account_id'] = self::account($db, $data['account_id'] ?? '');
        }
        $lines = self::checkLines($db, $kind, $lines);

        if ($id === null) {
            $id = (string) Model::on($db, 'erp_stock_documents')->save($row + ['kind' => $kind, 'status' => 'draft']);
        } else {
            Model::on($db, 'erp_stock_documents')->where('id', $id)->update($row);
            Model::on($db, 'erp_stock_document_lines')->where('document_id', $id)->delete();
        }
        foreach ($lines as $i => $line) {
            // Posting compares this with the stock at that time, so nothing that moved in between is lost
            $expected = $kind === 'count' ? Stock::onHand($db, $line['product_id'], $row['warehouse_id']) : null;
            Model::on($db, 'erp_stock_document_lines')->save($line + ['document_id' => $id, 'position' => $i + 1, 'expected' => $expected]);
        }

        return $id;
    }

    /** Start a count with a line for everything that is in stock in a warehouse. */
    public static function startCount(Connection $db, array $data, string $categoryId = ''): string
    {
        $warehouse = self::warehouse($db, $data['warehouse_id']);
        if (preg_match('/^[a-f0-9\-]{36}$/D', $categoryId) !== 1) {
            $categoryId = '';
        }
        $db->query('SELECT b.product_id FROM erp_stock_balances b JOIN erp_products p ON p.id = b.product_id
                    WHERE b.warehouse_id = :warehouse AND b.quantity > 0' . ($categoryId === '' ? '' : ' AND p.category_id IN ' . Categories::WITHIN) . ' ORDER BY p.name, p.code LIMIT ' . (self::MAX_LINES + 1));
        $db->arrayBind([':warehouse' => $warehouse] + ($categoryId === '' ? [] : [':category' => $categoryId]));
        $products = $db->resultSet() ?: [];
        if ($products === []) {
            throw new \DomainException('Nothing is in stock there. Start with an empty count instead.');
        }
        if (count($products) > self::MAX_LINES) {
            throw new \DomainException('More than ' . self::MAX_LINES . ' products are in stock there. Count one category at a time.');
        }

        return self::saveDraft($db, null, $data + ['kind' => 'count'], array_map(static fn(array $p): array => ['product_id' => $p['product_id'], 'quantity' => null], $products));
    }

    /** Move the goods and book their value. @return string The document's number */
    public static function post(Connection $db, string $id): string
    {
        Tx::require($db);
        $document = self::lock($db, $id, 'draft');
        $lines    = Model::on($db, 'erp_stock_document_lines')->where('document_id', $id)->orderBy('position', 'ASC')->get() ?: [];
        if ($lines === []) {
            throw new \DomainException('Add at least one product.');
        }
        Period::assertOpen($db, $document['document_date']);
        $number = Sequence::next($db, self::SEQUENCE, $document['document_date']);
        $entry  = ['date' => $document['document_date'], 'source_type' => self::SOURCE, 'source_id' => $id, 'kind' => $document['kind'], 'reference' => $number,
            'source_url' => "/admin/erp/inventory/documents/{$id}", 'description' => self::KINDS[$document['kind']][0] . ($document['note'] === '' ? '' : ": {$document['note']}")];

        $values = $document['kind'] === 'transfer'
            ? self::transfer($db, $entry, $lines, $document['warehouse_id'], $document['to_warehouse_id'])
            : self::adjust($db, $entry, $lines, $document);
        foreach ($lines as $i => $line) {
            Model::on($db, 'erp_stock_document_lines')->where('id', $line['id'])->update(['value' => $values[$i]]);
        }
        Tx::advance($db, 'erp_stock_documents', $id, 'draft', 'posted', [
            'number' => $number, 'posted_at' => date('Y-m-d H:i:s'), 'posted_by' => Auth::id(),
            'journal_id' => $document['kind'] === 'transfer' ? null : self::book($db, $entry, $values, $document),
        ]);

        return $number;
    }

    /** Undo a posted document: the goods go back, and the journal is reversed. */
    public static function reverse(Connection $db, string $id, string $date, string $reason): void
    {
        Tx::require($db);
        $document = self::lock($db, $id, 'posted');
        if ($reason === '') {
            throw new \DomainException('Say why the document is reversed.');
        }
        Period::checkDate($date);
        if ($date < $document['document_date']) {
            throw new \DomainException('The reversal cannot be dated before the document.');
        }
        $description = "Reversal of {$document['number']}: {$reason}";
        if ($document['kind'] === 'transfer') {
            // Only the place changes, so the goods go back at what they cost now
            self::transfer($db, ['date' => $date, 'source_type' => self::SOURCE, 'source_id' => $id, 'kind' => 'reversal', 'reference' => $document['number'], 'source_url' => "/admin/erp/inventory/documents/{$id}", 'description' => $description],
                Model::on($db, 'erp_stock_document_lines')->where('document_id', $id)->orderBy('position', 'ASC')->get(), $document['to_warehouse_id'], $document['warehouse_id']);
        } else {
            if (Model::on($db, 'erp_stock_moves')->select('id')->where('source_type', self::SOURCE)->where('source_id', $id)->get(1)) { // a count without differences moved nothing
                Stock::reverse($db, self::SOURCE, $id, $document['kind'], $date, $description);
            }
            if ($document['journal_id'] !== null) {
                Ledger::reverse($db, $document['journal_id'], $date, $reason);
            }
        }
        Tx::advance($db, 'erp_stock_documents', $id, 'posted', 'reversed', ['reversed_on' => $date, 'reversal_reason' => $reason]);
    }

    public static function deleteDraft(Connection $db, string $id): void
    {
        Tx::require($db);
        self::lock($db, $id, 'draft');
        Model::on($db, 'erp_stock_documents')->where('id', $id)->delete();
    }

    // -- Posting -----------------------------------------------------------------

    /** @return list<string> Value of each line */
    private static function transfer(Connection $db, array $entry, array $lines, string $from, string $to): array
    {
        $out    = static fn(array $line): array => ['product_id' => $line['product_id'], 'warehouse_id' => $from, 'quantity' => '-' . $line['quantity']];
        $values = array_map(static fn(string $value): string => ltrim($value, '-'), Stock::move($db, ['kind' => $entry['kind'] . '-out'] + $entry, array_map($out, $lines)));
        $in     = static fn(array $line, string $value): array => ['product_id' => $line['product_id'], 'warehouse_id' => $to, 'quantity' => $line['quantity'], 'value' => $value];
        Stock::move($db, ['kind' => $entry['kind'] . '-in'] + $entry, array_map($in, $lines, $values));

        return $values;
    }

    /** Goods in or out, or the differences of a count. @return list<string> Value of each line, negative for what left */
    private static function adjust(Connection $db, array $entry, array $lines, array $document): array
    {
        $moves  = [];
        // Before the counted quantities are compared, so that nothing moves in between
        $products = Stock::lock($db, array_column($lines, 'product_id'));
        $values = array_fill(0, count($lines), '0.0000');
        foreach ($lines as $i => $line) {
            $quantity = match ($document['kind']) {
                'receipt' => $line['quantity'],
                'issue'   => '-' . $line['quantity'],
                'count'   => self::difference($db, $line, $document['warehouse_id'], $products[$line['product_id']]),
            };
            if (!Money::isZero($quantity)) {
                $moves[$i] = ['product_id' => $line['product_id'], 'warehouse_id' => $document['warehouse_id'], 'quantity' => $quantity,
                    'value' => $line['unit_cost'] === null ? null : Money::mul($line['quantity'], $line['unit_cost'])];
            }
        }

        return $moves === [] ? $values : array_replace($values, array_combine(array_keys($moves), Stock::move($db, $entry, array_values($moves))));
    }

    private static function difference(Connection $db, array $line, string $warehouseId, array $product): string
    {
        if ($line['quantity'] === null) {
            throw new \DomainException("\"{$product['name']}\" has not been counted yet. Enter the quantity, 0 if there is none, or remove the line.");
        }
        $now = Stock::onHand($db, $line['product_id'], $warehouseId);
        if (Money::cmp($now, $line['expected']) !== 0) {
            throw new \DomainException("The stock of \"{$product['name']}\" changed from " . Money::plain($line['expected']) . ' to ' . Money::plain($now) . ' after the count was saved. Check the quantity and save the count again.');
        }

        return Money::sub($line['quantity'], $now);
    }

    /** @return ?string The journal, or null when nothing had a value */
    private static function book(Connection $db, array $entry, array $values, array $document): ?string
    {
        $in  = Money::add('0', ...array_filter($values, static fn(string $value): bool => Money::cmp($value, '0') > 0));
        $out = ltrim(Money::add('0', ...array_filter($values, static fn(string $value): bool => Money::cmp($value, '0') < 0)), '-');
        if (Money::isZero($in) && Money::isZero($out)) {
            return null;
        }
        $inventory = Accounts::forRole($db, 'inventory');
        $other     = $document['account_id'] ?? Accounts::forRole($db, 'stock_difference');
        if ($other === $inventory) {
            throw new \DomainException('Choose another account than the inventory account itself.');
        }

        return Ledger::post($db, ['kind' => 'entry', 'description' => "{$entry['reference']} {$entry['description']}"] + $entry, [
            ['account_id' => $inventory, 'debit' => $in], ['account_id' => $other, 'credit' => $in],
            ['account_id' => $other, 'debit' => $out], ['account_id' => $inventory, 'credit' => $out],
        ]);
    }

    // -- Checks ------------------------------------------------------------------

    /** @return list<array{product_id: string, quantity: ?string, unit_cost: ?string, note: string}> */
    private static function checkLines(Connection $db, string $kind, array $lines): array
    {
        if (count($lines) > self::MAX_LINES) {
            throw new \DomainException('A document can have at most ' . self::MAX_LINES . ' lines.');
        }
        $checked = $seen = [];
        foreach ($lines as $i => $line) {
            $error   = 'Line ' . ($i + 1) . ': ';
            $product = preg_match('/^[a-f0-9\-]{36}$/D', $line['product_id']) === 1 ? Model::on($db, 'erp_products')->where('id', $line['product_id'])->whereNull('deleted_at')->get(1) : null;
            if (!$product || $product['type'] !== 'stock') {
                throw new \DomainException($error . 'choose a product that is kept in stock.');
            }
            if ($line['quantity'] !== null) {
                if (Money::cmp($line['quantity'], '0') < ($kind === 'count' ? 0 : 1)) {
                    throw new \DomainException($error . ($kind === 'count' ? 'the quantity cannot be negative.' : 'the quantity has to be more than zero.'));
                }
                Stock::checkQuantity($db, $product['unit_id'], $line['quantity']);
            } elseif ($kind !== 'count') {
                throw new \DomainException($error . 'enter a quantity.');
            }
            if ($kind === 'count' && isset($seen[$product['id']])) {
                throw new \DomainException($error . "\"{$product['name']}\" is already in this count.");
            }
            $seen[$product['id']] = true;
            $cost = $kind === 'receipt' ? ($line['unit_cost'] ?? null) : null;
            if ($cost !== null && Money::cmp($cost, '0') < 0) {
                throw new \DomainException($error . 'the cost cannot be negative.');
            }
            $checked[] = ['product_id' => $product['id'], 'quantity' => $line['quantity'], 'unit_cost' => $cost, 'note' => mb_substr($line['note'] ?? '', 0, 255)];
        }

        return $checked;
    }

    private static function warehouse(Connection $db, string $id): string
    {
        $warehouse = preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1 ? Model::on($db, 'erp_warehouses')->where('id', $id)->where('is_active', 1)->get(1) : null;

        return $warehouse['id'] ?? throw new \DomainException('Choose a warehouse.');
    }

    private static function account(Connection $db, string $id): string
    {
        $account = preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1 ? Model::on($db, 'erp_accounts')->where('id', $id)->where('is_active', 1)->get(1) : null;
        if (!$account || in_array($account['category'], Accounts::CONTROL, true)) {
            throw new \DomainException('Choose the account that the value is booked to.');
        }

        return $account['id'];
    }

    private static function lock(Connection $db, string $id, string $status): array
    {
        $db->query('SELECT * FROM erp_stock_documents WHERE id = :id FOR UPDATE');
        $db->arrayBind([':id' => $id]);
        $document = $db->single() ?: throw new \DomainException('This document no longer exists.');
        if ($document['status'] !== $status) {
            throw new \DomainException($status === 'draft' ? 'This document has already been posted. Reverse it instead.' : 'Only a posted document can be reversed, and only once.');
        }

        return $document;
    }
}
