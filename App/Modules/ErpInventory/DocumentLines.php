<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpCore\Money;
use Core\Database\Connection;
use Core\Model;

/** Checks the lines of an order or invoice and fills in what the product already says. */
final class DocumentLines
{
    public const MAX = 200;

    /**
     * @param string $side "purchase" or "sales": which price and tax of the product apply
     * @param list<array{product_id?: string, account_id?: string, description?: string, quantity: string, unit_price: string, discount?: string, tax_id?: string}> $rows
     *        As typed. An empty price and tax come from the product; "none" means without tax.
     * @param list<int> $ordered Positions of rows that come from an existing order: they may keep a product that was retired since
     * @return list<array{product_id: ?string, account_id: ?string, is_stock: bool, description: string, quantity: string, unit_price: string, discount: string, tax_id: ?string}>
     * @throws \DomainException The message is meant for the user
     */
    public static function resolve(Connection $db, string $side, array $rows, array $ordered = []): array
    {
        if ($rows === []) {
            throw new \DomainException('Add at least one line.');
        }
        if (count($rows) > self::MAX) {
            throw new \DomainException('A document can have at most ' . self::MAX . ' lines.');
        }
        $lines = [];
        foreach (array_values($rows) as $i => $row) {
            try {
                $lines[] = self::line($db, $side, $row, in_array($i, $ordered, true));
            } catch (\DomainException $e) {
                throw new \DomainException('Line ' . ($i + 1) . ': ' . $e->getMessage());
            }
        }

        return $lines;
    }

    private static function line(Connection $db, string $side, array $row, bool $isOrdered): array
    {
        $product = null;
        if (($row['product_id'] ?? '') !== '') {
            $product = self::row($db, 'erp_products', $row['product_id']);
            if (!$product || (!$isOrdered && ($product['deleted_at'] !== null || !$product['is_active']))) {
                throw new \DomainException('This product no longer exists or is inactive.');
            }
        }
        $description = ($row['description'] ?? '') !== '' ? $row['description'] : ($product['name'] ?? '');
        if ($description === '') {
            throw new \DomainException('Choose a product or write a description.');
        }

        $quantity = Money::parse($row['quantity']);
        if (Money::cmp($quantity, '0') <= 0) {
            throw new \DomainException('The quantity has to be more than zero.');
        }
        if ($product) {
            Stock::checkQuantity($db, $product['unit_id'], $quantity);
        }
        $price    = $row['unit_price'] === '' ? ($product["{$side}_price"] ?? throw new \DomainException('Enter a price.')) : Money::parse($row['unit_price']);
        $discount = ($row['discount'] ?? '') === '' ? '0.0000' : Money::parse($row['discount']);
        if (Money::cmp($price, '0') < 0) {
            throw new \DomainException('The price cannot be negative.');
        }
        if (Money::cmp($discount, '0') < 0 || Money::cmp($discount, '100') > 0) {
            throw new \DomainException('A discount is between 0 and 100 percent.');
        }

        $isStock = $product !== null && $product['type'] === 'stock';

        return [
            'product_id' => $product['id'] ?? null, 'account_id' => $isStock ? null : self::account($db, $side, $row['account_id'] ?? ''), 'is_stock' => $isStock,
            'description' => mb_substr($description, 0, 255), 'quantity' => $quantity, 'unit_price' => $price, 'discount' => $discount, 'tax_id' => self::tax($db, $side, $row['tax_id'] ?? '', $product),
        ];
    }

    /** Services and other costs name the account they are booked to; for a sale it can be left to the default account. */
    private static function account(Connection $db, string $side, string $id): ?string
    {
        if ($id === '' && $side === 'sales') {
            return null;
        }
        $account = self::row($db, 'erp_accounts', $id);
        if (!$account || !$account['is_active'] || in_array($account['category'], [...Accounts::CONTROL, 'cash'], true)) {
            throw new \DomainException('choose the account it is booked to. Only goods in stock have one already.');
        }

        return $account['id'];
    }

    private static function tax(Connection $db, string $side, string $id, ?array $product): ?string
    {
        if ($id === 'none') {
            return null;
        }
        if ($id === '') {
            return $product["{$side}_tax_id"] ?? null;
        }

        return self::row($db, 'erp_taxes', $id)['id'] ?? throw new \DomainException('Choose a tax.');
    }

    private static function row(Connection $db, string $table, string $id): ?array
    {
        return preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1 ? (Model::on($db, $table)->where('id', $id)->get(1) ?: null) : null;
    }
}
