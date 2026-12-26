<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\Currency;
use App\CMS\Money;

/** Products and breadcrumbs for search engines (schema.org). It says nothing about stock, because the shop does not know. */
final class StructuredData
{
    /**
     * @param array         $product See Storefront::find(), with "pictures"
     * @param string        $url     Absolute address of the page
     * @param string        $siteUrl Put before the addresses of images
     */
    public static function product(array $product, string $url, string $siteUrl): array
    {
        $first  = $product['offers'][0];
        $prices = array_values(array_filter(array_column($product['offers'], 'price')));
        usort($prices, Money::cmp(...));
        $currency = Currency::current();
        $amount   = static fn(string $price): string => Money::round($price, (int) $currency['currency_decimals']);
        $offer    = match (true) {
            $prices === []                     => null,
            count($product['offers']) === 1    => ['@type' => 'Offer', 'price' => $amount($prices[0])] + ($first['on_sale'] && $first['sale_until'] !== null ? ['priceValidUntil' => substr($first['sale_until'], 0, 10)] : []),
            default                            => ['@type' => 'AggregateOffer', 'lowPrice' => $amount($prices[0]), 'highPrice' => $amount(end($prices)), 'offerCount' => count($prices)],
        };

        return ['@context' => 'https://schema.org', '@type' => 'Product'] + array_filter([
            'name'        => $product['name'],
            'description' => $product['description'],
            'url'         => $url,
            'image'       => array_map(static fn(array $picture): string => $siteUrl . $picture['url'], $product['pictures']),
            'sku'         => count($product['offers']) === 1 ? $first['code'] : null,
            'brand'       => $product['brand'] === '' ? null : ['@type' => 'Brand', 'name' => $product['brand']],
            'offers'      => $offer === null ? null : $offer + ['priceCurrency' => $currency['currency_code'], 'url' => $url],
        ]);
    }

    /** @param list<array{0: string, 1: string}> $trail Name and absolute address of each step */
    public static function breadcrumb(array $trail): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            static fn(array $step, int $i): array => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $step[0], 'item' => $step[1]], $trail, array_keys($trail)
        )];
    }

    /** For a script element: nothing in it can end the element. */
    public static function json(array $data): string
    {
        return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
