<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\Currency;
use App\CMS\Money;
use App\CMS\Tx;
use Core\Database\Connection;
use Core\Model;

/** Prices for customers, with everything included, and sales. The rule how they apply is in Items::sql(). */
final class Prices
{
    /**
     * Set the prices of an item.
     *
     * @param  array<string, array{price: ?string, sale_price: ?string}> $prices By product id; null for "as in the catalogue" and "no sale"
     * @param  ?string $from  When the sale begins and ends, as Y-m-d H:i:s in the site's timezone; null for no limit
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, string $itemId, array $prices, ?string $from = null, ?string $until = null): void
    {
        Tx::require($db);
        self::checkPeriod($from, $until);
        $item = Listings::item($db, $itemId);
        foreach (Listings::offers($db, $item) as $offer) {
            if (!isset($prices[$offer['product_id']])) {
                continue;
            }
            ['price' => $price, 'sale_price' => $sale] = array_map(static fn(?string $amount): ?string => $amount === null ? null : Money::toCurrency($amount), $prices[$offer['product_id']]);
            foreach ([$price, $sale] as $amount) {
                if ($amount !== null && Money::cmp($amount, '0') <= 0) {
                    throw new \DomainException("\"{$offer['name']}\": a price has to be more than zero. Leave it empty for the price of the catalogue.");
                }
            }
            $regular = $price ?? (Money::isZero($offer['catalogue_price']) ? null : $offer['catalogue_price']);
            if ($sale !== null && ($regular === null || Money::cmp($sale, $regular) >= 0)) {
                throw new \DomainException("\"{$offer['name']}\": the sale price has to be lower than " . ($regular === null ? 'the price, and there is none yet.' : Money::withSymbol($regular) . '.'));
            }
            $row = ['price' => $price, 'sale_price' => $sale, 'sale_from' => $sale === null ? null : $from, 'sale_until' => $sale === null ? null : $until];
            if (Model::on($db, 'shop_prices')->where('product_id', $offer['product_id'])->update($row) === 0 && ($price ?? $sale) !== null) {
                $db->query('INSERT INTO shop_prices (product_id, price, sale_price, sale_from, sale_until) VALUES (:id, :price, :sale, :from, :until)');
                $db->arrayBind([':id' => $offer['product_id'], ':price' => $price, ':sale' => $sale, ':from' => $row['sale_from'], ':until' => $row['sale_until']]);
                $db->execute();
            }
        }
        if ($item['listing_id'] !== null) {
            Listings::changed($item['listing_id']);
        }
    }

    /**
     * Start a sale for many products of the shop, or end it. It replaces the sale a product may have.
     *
     * @param  list<array> $sets    What is in it, see Storefront
     * @param  ?int        $percent Off the price without a sale; null ends the sale
     * @return int How many products and variants
     * @throws \DomainException The message is meant for the user
     */
    public static function sale(Connection $db, array $sets, ?int $percent, ?string $from = null, ?string $until = null): int
    {
        Tx::require($db);
        self::checkPeriod($from, $until);
        if ($percent !== null && ($percent < 1 || $percent > 95)) {
            throw new \DomainException('Enter a discount from 1 to 95 percent.');
        }
        [$scope, $binds] = Storefront::scope($sets);
        $db->query(Items::sql() . "SELECT DISTINCT l.id FROM {$scope}");
        $db->arrayBind($binds);
        $listings = array_column($db->resultSet() ?: [], 'id');

        if ($percent === null) {
            $db->query(Items::sql() . "UPDATE shop_prices SET sale_price = NULL, sale_from = NULL, sale_until = NULL WHERE sale_price IS NOT NULL AND product_id IN (SELECT o.product_id FROM {$scope})");
            $db->arrayBind($binds);
        } else {
            $decimals = (int) Currency::current()['currency_decimals'];
            $db->query(Items::sql() . "INSERT INTO shop_prices (product_id, sale_price, sale_from, sale_until)
                SELECT product_id, amount, CAST(:from AS TIMESTAMP), CAST(:until AS TIMESTAMP)
                FROM (SELECT DISTINCT o.product_id, o.regular, ROUND(o.regular * :rest / 100, {$decimals}) AS amount FROM {$scope}) reduced WHERE amount > 0 AND amount < regular
                ON CONFLICT (product_id) DO UPDATE SET sale_price = EXCLUDED.sale_price, sale_from = EXCLUDED.sale_from, sale_until = EXCLUDED.sale_until");
            $db->arrayBind([':from' => $from, ':until' => $until, ':rest' => 100 - $percent] + $binds);
        }
        $db->execute();
        $changed = $db->rowCount();
        Listings::changed(...$listings);

        return $changed;
    }

    /**
     * A date and time from a form, or null when it is empty.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function time(string $input): ?string
    {
        if ($input === '') {
            return null;
        }
        $time = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($input, 0, 16));
        if (!$time || $time->format('Y-m-d\TH:i') !== substr($input, 0, 16)) {
            throw new \DomainException("\"{$input}\" is not a date and time.");
        }

        return $time->format('Y-m-d H:i:s');
    }

    private static function checkPeriod(?string $from, ?string $until): void
    {
        if ($until !== null && ($until <= ($from ?? '') || $until <= date('Y-m-d H:i:s'))) {
            throw new \DomainException('The sale has to end after it begins, and in the future.');
        }
    }
}
