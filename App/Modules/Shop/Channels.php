<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\Csv;
use App\CMS\Money;
use App\CMS\Slug;
use App\CMS\Tx;
use App\Modules\Catalog\Products;
use Core\Database\Connection;
use Core\Model;
use Core\Utilities\Text\Str;

/** Marketplaces where customers can buy, and the address of each product there. */
final class Channels
{
    public const MAX_ROWS = 5000;

    /** Name => hosts whose addresses are accepted, subdomains included */
    private const COMMON = [
        'Shopee'      => ['shopee.co.id', 'shp.ee'],
        'Tokopedia'   => ['tokopedia.com', 'tokopedia.link'],
        'TikTok Shop' => ['tiktok.com', 'shop-id.tokopedia.com'],
        'Lazada'      => ['lazada.co.id'],
        'Blibli'      => ['blibli.com'],
    ];

    public static function seed(Connection $db): void
    {
        if (Model::on($db, 'shop_channels')->get(1)) {
            return;
        }
        $position = 0;
        foreach (self::COMMON as $name => $hosts) {
            Model::on($db, 'shop_channels')->save(['name' => $name, 'slug' => Str::slug($name), 'hosts' => json_encode($hosts), 'position' => ++$position]);
        }
    }

    /** @return list<array> With "links", the number of products that have one */
    public static function list(Connection $db, bool $onlyActive = false): array
    {
        $db->query('SELECT c.*, (SELECT COUNT(DISTINCT k.listing_id) FROM shop_channel_links k WHERE k.channel_id = c.id) AS links FROM shop_channels c' . ($onlyActive ? ' WHERE c.is_active' : '') . ' ORDER BY c.position, c.name');

        return $db->resultSet() ?: [];
    }

    /**
     * Create a marketplace, or change an existing one.
     *
     * @param  array{name: string, hosts: list<string>, position: int, is_active: bool} $data
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, ?string $id, array $data): string
    {
        Tx::require($db);
        if ($data['name'] === '') {
            throw new \DomainException('The name is required.');
        }
        if ($data['position'] < 0 || $data['position'] > 9999) {
            throw new \DomainException('The order is a number from 0 to 9999.');
        }
        $hosts = array_values(array_unique(array_map(strtolower(...), $data['hosts'])));
        foreach ($hosts as $host) {
            if (preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/D', $host) !== 1) {
                throw new \DomainException("\"{$host}\" is not the name of a website, such as shopee.co.id.");
            }
        }
        if ($hosts === []) {
            throw new \DomainException('Enter at least one website whose addresses are accepted.');
        }
        $row = ['name' => $data['name'], 'hosts' => json_encode($hosts), 'position' => $data['position'], 'is_active' => $data['is_active'] ? 1 : 0];
        if ($id === null) {
            return (string) Model::on($db, 'shop_channels')->save($row + ['slug' => Slug::unique('shop_channels', Str::slug($data['name']) ?: 'marketplace', null, [], $db)]);
        }
        foreach (Model::on($db, 'shop_channel_links')->select('url')->where('channel_id', $id)->get() ?: [] as $link) {
            if (!self::isOn($link['url'], $hosts)) {
                throw new \DomainException("A product has the address {$link['url']}, so its website has to stay in the list.");
            }
        }
        if (Model::on($db, 'shop_channels')->where('id', Products::uuid($id))->update($row) !== 1) {
            throw new \DomainException('This marketplace no longer exists.');
        }
        self::announce($db, $id);

        return $id;
    }

    /** Show the buttons of these marketplaces, and of no others. */
    public static function show(Connection $db, array $ids): void
    {
        Tx::require($db);
        foreach (self::list($db) as $channel) {
            $isActive = in_array($channel['id'], $ids, true);
            if ($isActive !== (bool) $channel['is_active']) {
                Model::on($db, 'shop_channels')->where('id', $channel['id'])->update(['is_active' => $isActive ? 1 : 0]);
                self::announce($db, $channel['id']);
            }
        }
    }

    /** @throws \DomainException The message is meant for the user */
    public static function delete(Connection $db, string $id): void
    {
        Tx::require($db);
        if (Model::on($db, 'shop_channel_links')->select('id')->where('channel_id', Products::uuid($id))->get(1)) {
            throw new \DomainException('Products have links to this marketplace. Deactivate it instead, or remove the links first.');
        }
        Model::on($db, 'shop_channels')->where('id', Products::uuid($id))->delete();
    }

    /**
     * The links of a listing, those of active marketplaces in their order.
     *
     * @return list<array{channel_id: string, channel: string, slug: string, product_id: ?string, url: string, price: ?string}>
     */
    public static function links(Connection $db, ?string $listingId, bool $all = false): array
    {
        $db->query('SELECT k.channel_id, c.name AS channel, c.slug, k.product_id, k.url, k.price FROM shop_channel_links k JOIN shop_channels c ON c.id = k.channel_id
            WHERE k.listing_id = :id' . ($all ? '' : ' AND c.is_active') . ' ORDER BY c.position, c.name, k.product_id NULLS FIRST');
        $db->arrayBind([':id' => Products::uuid($listingId)]);

        return $db->resultSet() ?: [];
    }

    /** Of these links, the one for each marketplace that fits a variant: its own, else that for all. @return list<array> */
    public static function forProduct(array $links, string $productId): array
    {
        $fitting = [];
        foreach ($links as $link) {
            if ($link['product_id'] === $productId || ($link['product_id'] === null && !isset($fitting[$link['channel_id']]))) {
                $fitting[$link['channel_id']] = $link;
            }
        }

        return array_values($fitting);
    }

    /**
     * Replace the links of an item.
     *
     * @param  list<array{channel_id: string, product_id: ?string, url: string, price: ?string}> $links Without product_id for all variants
     * @throws \DomainException The message is meant for the user
     */
    public static function saveLinks(Connection $db, string $itemId, array $links): void
    {
        Tx::require($db);
        $item     = Listings::item($db, $itemId);
        $listing  = $item['listing_id'] ?? Listings::save($db, $itemId);
        $products = $item['kind'] === 'group' ? array_column(Listings::offers($db, $item), 'name', 'product_id') : [];
        $channels = array_column(self::list($db), null, 'id');
        $rows     = [];
        foreach ($links as $link) {
            $channel = $channels[$link['channel_id']] ?? throw new \DomainException('Choose a marketplace.');
            $product = $link['product_id'];
            if ($product !== null && !isset($products[$product])) {
                throw new \DomainException('Choose a variant of this product.');
            }
            self::checkUrl($link['url'], $channel);
            if ($link['price'] !== null && Money::cmp($link['price'], '0') <= 0) {
                throw new \DomainException('A price has to be more than zero. Leave it empty when it is the same.');
            }
            if (isset($rows[$channel['id'] . $product])) {
                throw new \DomainException("There are two links to {$channel['name']} for " . ($product === null ? 'the same product.' : "\"{$products[$product]}\"."));
            }
            $rows[$channel['id'] . $product] = ['listing_id' => $listing, 'channel_id' => $channel['id'], 'product_id' => $product, 'url' => $link['url'], 'price' => $link['price']];
        }
        Model::on($db, 'shop_channel_links')->where('listing_id', $listing)->delete();
        foreach ($rows as $row) {
            Model::on($db, 'shop_channel_links')->save($row);
        }
        Listings::changed($listing);
    }

    /** Only secure addresses on the websites of the marketplace, so that a button never leads anywhere else. @throws \DomainException The message is meant for the user */
    public static function checkUrl(string $url, array $channel): void
    {
        $hosts = json_decode($channel['hosts'], true);
        if (strlen($url) > 500) {
            throw new \DomainException('An address can have at most 500 characters.');
        }
        if (!self::isOn($url, $hosts)) {
            throw new \DomainException("\"{$url}\" is not an address on {$channel['name']}. It has to begin with https:// and be on " . implode(' or ', $hosts) . '.');
        }
    }

    /** One row per product and variant, with the address on each marketplace. Begins with the names of the columns. */
    public static function export(Connection $db): \Generator
    {
        $channels = self::list($db);
        yield ['code', 'name', ...array_column($channels, 'slug')];
        $links = [];
        $db->query('SELECT l.item_id, k.channel_id, c.slug, k.product_id, k.url FROM shop_channel_links k JOIN shop_channels c ON c.id = k.channel_id JOIN shop_listings l ON l.id = k.listing_id');
        foreach ($db->resultSet() ?: [] as $link) {
            $links[$link['item_id']][] = $link;
        }
        $db->query(Items::sql() . 'SELECT o.item_id, o.product_id, o.code, o.name FROM offers o JOIN items i ON i.id = o.item_id ORDER BY i.name, i.id, o.code');
        foreach ($db->resultSet() ?: [] as $offer) {
            $urls = array_column(self::forProduct($links[$offer['item_id']] ?? [], $offer['product_id']), 'url', 'slug');
            yield [$offer['code'], $offer['name'], ...array_map(static fn(array $channel): string => $urls[$channel['slug']] ?? '', $channels)];
        }
    }

    /**
     * Read the addresses from such a file. Marketplaces it has no column for stay as they are, and an empty cell removes the
     * link. When all variants of a product have the same address, it becomes one link for all of them.
     *
     * @return int How many products changed
     * @throws \DomainException The message is meant for the user
     */
    public static function import(Connection $db, string $csv): int
    {
        Tx::require($db);
        $channels = array_column(self::list($db), null, 'slug');
        $rows     = Csv::read($csv, ['code', ...array_keys($channels)], 'code', self::MAX_ROWS, 'products');
        $db->query(Items::sql() . 'SELECT o.code, o.product_id, o.item_id FROM offers o JOIN items i ON i.id = o.item_id');
        $known  = array_column($db->resultSet() ?: [], null, 'code');
        $items  = $errors = [];
        foreach ($rows as $line => $row) {
            $code = strtoupper($row['code']);
            try {
                $offer = $known[$code] ?? throw new \DomainException("There is no active product with the code \"{$row['code']}\".");
                foreach (array_diff_key($row, ['code' => 1]) as $slug => $url) {
                    if ($url !== '') {
                        self::checkUrl($url, $channels[$slug]);
                    }
                    $items[$offer['item_id']][$slug][$offer['product_id']] = $url;
                }
            } catch (\DomainException $e) {
                $errors[$line] = $e->getMessage();
            }
        }
        Csv::refuse($errors);

        foreach ($items as $itemId => $byChannel) {
            $item  = Listings::item($db, $itemId);
            $all   = array_column(Listings::offers($db, $item), 'product_id');
            $links = self::links($db, $item['listing_id'], true);
            $new   = array_values(array_filter($links, static fn(array $link): bool => !isset($byChannel[$link['slug']])));
            foreach ($byChannel as $slug => $urls) {
                $old = array_values(array_filter($links, static fn(array $link): bool => $link['slug'] === $slug));
                $was = [];
                foreach ($all as $productId) {
                    $was[$productId] = self::forProduct($old, $productId)[0] ?? ['url' => '', 'price' => null];
                    $urls[$productId] ??= $was[$productId]['url']; // variants the file does not name keep theirs
                }
                $prices = array_map(static fn(array $link): ?string => $link['price'], $was);
                if (count(array_unique($urls)) === 1 && count(array_unique($prices)) === 1) {
                    $urls = ['' => reset($urls)];
                }
                foreach (array_filter($urls, static fn(string $url): bool => $url !== '') as $productId => $url) {
                    $new[] = ['channel_id' => $channels[$slug]['id'], 'product_id' => $productId ?: null, 'url' => $url, 'price' => $productId === '' ? reset($prices) : $prices[$productId]];
                }
            }
            // A product without variants is its own only offer
            self::saveLinks($db, $itemId, $item['kind'] === 'group' ? $new : array_map(static fn(array $link): array => ['product_id' => null] + $link, $new));
        }

        return count($items);
    }

    /** @param list<string> $hosts */
    private static function isOn(string $url, array $hosts): bool
    {
        $parts = filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : [];
        $host  = strtolower($parts['host'] ?? '');

        return ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && !isset($parts['port'])
            && array_filter($hosts, static fn(string $allowed): bool => $host === $allowed || str_ends_with($host, ".{$allowed}")) !== [];
    }

    private static function announce(Connection $db, string $id): void
    {
        $db->query('SELECT DISTINCT listing_id FROM shop_channel_links WHERE channel_id = :id');
        $db->arrayBind([':id' => $id]);
        Listings::changed(...array_column($db->resultSet() ?: [], 'listing_id'));
    }
}
