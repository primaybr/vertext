<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\PageCache;
use App\CMS\Publication;
use App\CMS\Slug;
use App\CMS\Tx;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Products;
use Core\Database\Connection;
use Core\Model;
use Core\Utilities\Text\Str;

/** Which items of the catalogue are in the shop, under which address and with which texts. */
final class Listings
{
    public const FILTERS = ['' => 'All', 'in' => 'In the shop', 'out' => 'Not in the shop', 'sale' => 'On sale', 'no-price' => 'Without price', 'no-image' => 'Without image', 'no-link' => 'Without link'];

    private const LINKED = 'EXISTS (SELECT 1 FROM shop_channel_links k JOIN shop_channels c ON c.id = k.channel_id AND c.is_active WHERE k.listing_id = l.id)';

    /** @return list<array> Items of the catalogue with their listing, if any, and prices; "images" can be those of a variant */
    public static function list(Connection $db, string $filter = '', string $search = '', string $categoryId = '', int $limit = 30, int $offset = 0): array
    {
        [$from, $binds] = self::from($filter, $search, $categoryId);
        $db->query(Items::sql() . 'SELECT i.id, i.kind, i.name, i.brand, ' . Items::IMAGES . " AS images, l.id AS listing_id, l.slug, l.status, l.badge,
            o.variants, o.price, o.price_to, o.regular, o.on_sale, (SELECT COUNT(DISTINCT k.channel_id) FROM shop_channel_links k WHERE k.listing_id = l.id) AS links
            {$from} ORDER BY i.name, i.id LIMIT {$limit} OFFSET {$offset}");
        $db->arrayBind($binds);

        return $db->resultSet() ?: [];
    }

    public static function count(Connection $db, string $filter = '', string $search = '', string $categoryId = ''): int
    {
        [$from, $binds] = self::from($filter, $search, $categoryId);
        $db->query(Items::sql() . 'SELECT COUNT(*) AS n ' . $from);
        $db->arrayBind($binds);

        return (int) $db->single()['n'];
    }

    /**
     * An item of the catalogue with its listing: id, kind, name, description, options, and listing_id, slug, status, badge,
     * seo_title and seo_description, which are null when it was never in the shop.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function item(Connection $db, string $id): array
    {
        $db->query(Items::sql() . 'SELECT i.*, l.id AS listing_id, l.slug, l.status, l.badge, l.seo_title, l.seo_description FROM items i LEFT JOIN shop_listings l ON l.item_id = i.id WHERE i.id = :id');
        $db->arrayBind([':id' => Products::uuid($id)]);

        return $db->single() ?: throw new \DomainException('This product is no longer in the catalogue, or it is inactive.');
    }

    /** @return list<array> The offers of an item, in the order of its options; see Items */
    public static function offers(Connection $db, array $item): array
    {
        $db->query(Items::sql() . 'SELECT o.* FROM offers o WHERE o.item_id = :id ORDER BY o.code');
        $db->arrayBind([':id' => $item['id']]);
        $options = json_decode($item['options'], true);
        $offers  = [];
        foreach ($db->resultSet() ?: [] as $offer) {
            $values = json_decode((string) $offer['option_values'], true) ?? [];
            $offer['values'] = $offer['sort'] = [];
            foreach ($options as $option) {
                $offer['values'][$option['name']] = $values[$option['name']] ?? '';
                $offer['sort'][]                  = (int) array_search($values[$option['name']] ?? '', $option['values'], true);
            }
            $offers[] = $offer;
        }
        usort($offers, static fn(array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return $offers;
    }

    /**
     * Change the listing of an item, or create it.
     *
     * @param  array $data status (draft or published), slug, badge, seo_title, seo_description; those left out keep their value
     * @return string Id of the listing
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, string $itemId, array $data = []): string
    {
        Tx::require($db);
        $item = self::item($db, $itemId);
        $row  = array_intersect_key($data, ['status' => 1, 'slug' => 1, 'badge' => 1, 'seo_title' => 1, 'seo_description' => 1]);
        if (isset($row['slug']) || $item['listing_id'] === null) {
            $row['slug'] = Slug::unique('shop_listings', Str::slug($row['slug'] ?? '') ?: (Str::slug($item['name']) ?: 'product'), $item['listing_id'], [], $db);
        }
        if ($item['listing_id'] === null) {
            $id = (string) Model::on($db, 'shop_listings')->save($row + [$item['kind'] . '_id' => $itemId, 'published_at' => ($row['status'] ?? '') === 'published' ? date('Y-m-d H:i:s') : null]);
        } else {
            $id      = $item['listing_id'];
            $current = Model::on($db, 'shop_listings')->select('slug, former_slugs, published_at')->where('id', $id)->get(1);
            if (isset($row['slug']) && $row['slug'] !== $current['slug']) { // whoever knows the old address is sent to the new one
                $row['former_slugs'] = json_encode(array_values(array_unique([...array_diff(json_decode($current['former_slugs'], true), [$row['slug']]), $current['slug']])));
            }
            if (($row['status'] ?? '') === 'published' && $current['published_at'] === null) {
                $row['published_at'] = date('Y-m-d H:i:s');
            }
            if ($row !== []) {
                Model::on($db, 'shop_listings')->where('id', $id)->update($row);
            }
        }
        self::changed($id);

        return $id;
    }

    /** Publish everything of a category and below it, or of the whole catalogue. @return int How many were not in the shop before */
    public static function publishAll(Connection $db, string $categoryId = ''): int
    {
        if ($categoryId !== '' && Products::uuid($categoryId) !== $categoryId) {
            throw new \DomainException('Choose a category.'); // it would count as none, which means everything
        }
        $ids = array_column(self::list($db, 'out', '', $categoryId, 100000), 'id');
        foreach ($ids as $id) {
            self::save($db, $id, ['status' => 'published']);
        }

        return count($ids);
    }

    /** Announce a change once everything is saved: of the listing itself, its prices or its links. */
    public static function changed(string ...$ids): void
    {
        foreach ($ids as $id) {
            Tx::collect('shop.listing.changed', $id, static fn(array $all) => Publication::changed('shop_listings', array_values(array_unique($all))));
        }
    }

    /** Listener for "catalog.product.changed". */
    public static function onProductsChanged(array $payload): void
    {
        $db = ($orm = new Model('shop_listings'))->db;
        $db->query('SELECT l.id FROM shop_listings l WHERE l.item_id IN (SELECT COALESCE(p.group_id, p.id) FROM erp_products p WHERE p.id = ANY(CAST(:ids AS UUID[])))');
        $db->arrayBind([':ids' => '{' . implode(',', array_column($payload['products'], 'id')) . '}']);
        $ids = array_column($db->resultSet() ?: [], 'id');
        // Nothing in the shop is among them, but a group they have just left can be
        $ids === [] ? PageCache::flushPages() : Publication::changed('shop_listings', $ids);
    }

    /** @return array{0: string, 1: array} */
    private static function from(string $filter, string $search, string $categoryId): array
    {
        $in    = "l.status = 'published'";
        $where = match ($filter) {
            'in'       => " AND {$in}",
            'out'      => " AND l.status IS DISTINCT FROM 'published' AND o.item_id IS NOT NULL",
            'sale'     => " AND {$in} AND o.on_sale",
            'no-price' => " AND {$in} AND o.price IS NULL",
            'no-image' => " AND {$in} AND " . Items::IMAGES . " = CAST('[]' AS JSONB)",
            'no-link'  => " AND {$in} AND NOT " . self::LINKED,
            default    => '',
        };
        $binds = [];
        if ($search !== '') {
            $where .= " AND (CONCAT_WS(' ', i.name, i.brand) ILIKE :search OR EXISTS (SELECT 1 FROM offers s WHERE s.item_id = i.id AND s.code ILIKE :code))";
            $binds  = [':search' => $like = '%' . addcslashes($search, '%_\\') . '%', ':code' => $like];
        }
        if (Products::uuid($categoryId) === $categoryId) {
            $where .= ' AND i.category_id IN ' . Categories::WITHIN;
            $binds[':category'] = $categoryId;
        }

        return ['FROM items i LEFT JOIN shop_listings l ON l.item_id = i.id LEFT JOIN ' . Items::summary() . " o ON o.item_id = i.id WHERE TRUE{$where}", $binds];
    }
}
