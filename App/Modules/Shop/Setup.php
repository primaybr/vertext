<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\Currency;
use App\CMS\Tx;
use Core\Database\Connection;
use Core\Model;

/** First setup of the shop: its name, the currency, the marketplaces, and what is in it. */
final class Setup
{
    /** Until somebody has done it, or has put products into the shop without it. */
    public static function isDue(Connection $db): bool
    {
        return Settings::kept($db, 'shop_setup_at') === ''
            && !Model::on($db, 'shop_listings')->select('id')->get(1);
    }

    /**
     * @param  string      $products '' for none, "samples", or "all" for everything in the catalogue
     * @param  string|null $currency One of Currency::COMMON; null or the present one changes nothing
     * @param  list<string>|null $channels Ids of the marketplaces to show; null changes nothing
     * @return int How many products are in the shop now
     * @throws \DomainException The message is meant for the user
     */
    public static function run(Connection $db, string $title, string $products = '', ?string $currency = null, ?array $channels = null): int
    {
        Tx::require($db);
        $db->query("SELECT pg_advisory_xact_lock(hashtext('shop.setup'))");
        $db->execute();
        if (!self::isDue($db)) {
            throw new \DomainException('The shop has already been set up. Change it under Shop > Settings.');
        }
        Settings::save($db, ['shop_title' => $title] + Settings::all());
        if ($currency !== null && $currency !== Currency::current()['currency_code']) {
            if (Currency::module() !== null) {
                throw new \DomainException('The currency is set in the company profile.');
            }
            Currency::save($db, Currency::common($currency));
        }
        if ($channels !== null) {
            Channels::show($db, $channels);
        }
        $added = match ($products) {
            ''        => 0,
            'samples' => Samples::add($db),
            'all'     => Listings::publishAll($db),
            default   => throw new \DomainException('Choose the products.'),
        };
        Settings::keep($db, 'shop_setup_at', date('Y-m-d H:i:s'));

        return $added;
    }
}
