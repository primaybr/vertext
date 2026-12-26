<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Details;
use App\Modules\Catalog\Products;
use Core\Database\Connection;
use Core\Model;

/**
 * What visitors see. Which products a page has is described by sets of conditions, and a product has to meet all sets:
 * one for the page, such as a collection, and one for what the visitor chose. A set can have
 *
 *   q              list of words the name, brand, description or code contains
 *   category_id    this category or one below it
 *   collection_id  picked by hand for this collection
 *   brands         list of names
 *   options        name => list of values, such as Size => [M, L]
 *   min, max       price
 *   sale           true for products on sale
 *   slugs          these products
 *   except         id of a listing to leave out
 *
 * Conditions about variants (options, price, sale) have to be met by one and the same variant.
 */
final class Storefront
{
    public const SORTS = ['newest', 'popular', 'price', 'price-desc', 'name'];

    /** Days of visits that make a product popular */
    private const POPULAR_DAYS = 30;

    /**
     * SQL of all published offers that meet the sets, after FROM.
     *
     * @param  list<array> $sets
     * @param  string      $join Another table, before the conditions
     * @return array{0: string, 1: array}
     */
    public static function scope(array $sets, string $join = ''): array
    {
        $where = ["l.status = 'published'"];
        $binds = [];
        $bind  = static function (mixed $value) use (&$binds): string {
            $binds[$name = ':s' . count($binds)] = $value;

            return $name;
        };
        foreach ($sets as $set) {
            foreach ($set['q'] ?? [] as $word) {
                $like    = $bind('%' . addcslashes($word, '%_\\') . '%');
                $code    = $bind('%' . addcslashes($word, '%_\\') . '%');
                $where[] = "(CONCAT_WS(' ', i.name, i.brand, i.description) ILIKE {$like} OR o.code ILIKE {$code})";
            }
            if (isset($set['category_id'])) {
                $where[] = 'i.category_id IN ' . str_replace(':category', $bind($set['category_id']), Categories::WITHIN);
            }
            if (isset($set['collection_id'])) {
                $where[] = 'l.id IN (SELECT listing_id FROM shop_collection_items WHERE collection_id = ' . $bind($set['collection_id']) . ')';
            }
            if (!empty($set['brands'])) {
                $where[] = 'i.brand IN (' . implode(', ', array_map($bind, $set['brands'])) . ')';
            }
            foreach ($set['options'] ?? [] as $name => $values) {
                $where[] = 'o.option_values ->> CAST(' . $bind((string) $name) . ' AS TEXT) IN (' . implode(', ', array_map($bind, $values)) . ')';
            }
            foreach (['min' => '>=', 'max' => '<='] as $limit => $is) {
                if (isset($set[$limit])) {
                    $where[] = "o.price {$is} CAST(" . $bind($set[$limit]) . ' AS NUMERIC)';
                }
            }
            if (!empty($set['sale'])) {
                $where[] = 'o.on_sale';
            }
            if (isset($set['slugs'])) {
                $where[] = $set['slugs'] === [] ? 'FALSE' : 'l.slug IN (' . implode(', ', array_map($bind, $set['slugs'])) . ')';
            }
            if (isset($set['except'])) {
                $where[] = 'l.id <> ' . $bind($set['except']);
            }
        }

        return ['shop_listings l JOIN items i ON i.id = l.item_id JOIN offers o ON o.item_id = i.id' . $join . ' WHERE ' . implode(' AND ', $where), $binds];
    }

    /**
     * @param  string $sort One of SORTS, or the id of a collection for the order its products were put in
     * @return list<array> listing_id, slug, badge, id, name, brand, price, price_to, regular, on_sale, variants, images
     */
    public static function products(Connection $db, array $sets, string $sort = 'newest', int $limit = 24, int $offset = 0): array
    {
        [$scope, $binds] = self::scope($sets);
        $order = match ($sort) {
            'popular'    => '(SELECT COALESCE(SUM(v.total), 0) FROM shop_visits v WHERE v.listing_id = l.id AND v.day > :since) DESC, l.published_at DESC',
            'price'      => 'o.price ASC NULLS LAST',
            'price-desc' => 'o.price_to DESC NULLS LAST',
            'name'       => 'i.name',
            'newest'     => 'l.published_at DESC',
            default      => '(SELECT c.position FROM shop_collection_items c WHERE c.listing_id = l.id AND c.collection_id = :collection), l.published_at DESC',
        };
        $binds += match (true) {
            $sort === 'popular' => [':since' => date('Y-m-d', strtotime('-' . self::POPULAR_DAYS . ' days'))],
            !in_array($sort, self::SORTS, true) => [':collection' => Products::uuid($sort)],
            default => [],
        };
        $db->query(Items::sql() . 'SELECT l.id AS listing_id, l.slug, l.badge, i.id, i.name, i.brand, o.price, o.price_to, o.regular, o.on_sale, o.variants, ' . Items::IMAGES . ' AS images
            FROM shop_listings l JOIN items i ON i.id = l.item_id JOIN ' . Items::summary($scope) . " o ON o.item_id = i.id ORDER BY {$order}, i.name, l.id LIMIT {$limit} OFFSET {$offset}");
        $db->arrayBind($binds);

        return $db->resultSet() ?: [];
    }

    public static function count(Connection $db, array $sets): int
    {
        [$scope, $binds] = self::scope($sets);
        $db->query(Items::sql() . "SELECT COUNT(DISTINCT l.id) AS n FROM {$scope}");
        $db->arrayBind($binds);

        return (int) $db->single()['n'];
    }

    /**
     * What visitors can narrow these products down by.
     *
     * @return array{brands: array<string, int>, options: array<string, array<string, int>>, min: ?string, max: ?string, sale: bool} With the number of products
     */
    public static function facets(Connection $db, array $sets): array
    {
        [$scope, $binds] = self::scope($sets);
        [$pairs]         = self::scope($sets, ' CROSS JOIN LATERAL jsonb_each_text(o.option_values) v');
        $rows = static function (string $sql) use ($db, $binds): array {
            $db->query(Items::sql() . $sql);
            $db->arrayBind($binds);

            return $db->resultSet() ?: [];
        };
        $range = $rows("SELECT MIN(o.price) AS min, MAX(o.price) AS max, COALESCE(BOOL_OR(o.on_sale), FALSE) AS sale FROM {$scope}")[0];

        $counts = [];
        foreach ($rows("SELECT v.key, v.value, COUNT(DISTINCT l.id) AS n FROM {$pairs} GROUP BY v.key, v.value") as $row) {
            $counts[$row['key']][$row['value']] = (int) $row['n'];
        }
        $options = [];
        foreach ($rows("SELECT i.options, MIN(i.name) AS first FROM {$scope} AND i.kind = 'group' GROUP BY i.options ORDER BY first") as $row) {
            foreach (Details::decode($row['options']) as $option) { // in the order the shop owner gave them
                $options[$option['name']] = ($options[$option['name']] ?? []) + array_intersect_key($counts[$option['name']] ?? [], array_flip($option['values']));
                uksort($options[$option['name']], self::byPosition($option['values']));
            }
        }

        return [
            'brands'  => array_column($rows("SELECT i.brand, COUNT(DISTINCT l.id) AS n FROM {$scope} AND i.brand <> '' GROUP BY i.brand ORDER BY i.brand"), 'n', 'brand'),
            'options' => $options, 'min' => $range['min'], 'max' => $range['max'], 'sale' => (bool) $range['sale'],
        ];
    }

    /** @return list<array> Categories with products in the shop, parents first, with "total" including those below */
    public static function categories(Connection $db): array
    {
        [$scope, $binds] = self::scope([]);
        $db->query(Items::sql() . "SELECT i.category_id, COUNT(DISTINCT l.id) AS n FROM {$scope} AND i.category_id IS NOT NULL GROUP BY i.category_id");
        $db->arrayBind($binds);
        $own  = array_column($db->resultSet() ?: [], 'n', 'category_id');
        $tree = array_column(Categories::tree($db), null, 'id');
        foreach ($tree as $id => $category) {
            $tree[$id]['total'] = ($tree[$id]['total'] ?? 0) + ($own[$id] ?? 0);
        }
        foreach (array_reverse(array_keys($tree)) as $id) { // children come after their parents
            if ($tree[$id]['parent_id'] !== null) {
                $tree[$tree[$id]['parent_id']]['total'] += $tree[$id]['total'];
            }
        }

        return array_values(array_filter($tree, static fn(array $category): bool => $category['total'] > 0));
    }

    /**
     * Everything about one published product.
     *
     * @return array|null The item with listing_id, slug, badge, seo_title, seo_description, "offers" (see Items) and "links" (see Channels);
     *                    only "moved" (slug, variant), when it has another address now; null when it is not in the shop
     */
    public static function find(Connection $db, string $slug): ?array
    {
        $listing = Model::on($db, 'shop_listings')->where('slug', $slug)->where('status', 'published')->get(1);
        if ($listing) {
            try {
                $item   = Listings::item($db, $listing['item_id']);
                $offers = Listings::offers($db, $item);
            } catch (\DomainException) {
                return $listing['product_id'] === null ? null : self::asVariant($db, $listing['product_id']);
            }

            return $offers === [] ? null : ['offers' => $offers, 'links' => Channels::links($db, $listing['id'])] + $item;
        }
        $db->query("SELECT slug FROM shop_listings WHERE status = 'published' AND former_slugs @> CAST(:slug AS JSONB)");
        $db->arrayBind([':slug' => json_encode([$slug])]);
        $moved = $db->single();

        return $moved ? ['moved' => ['slug' => $moved['slug'], 'variant' => '']] : null;
    }

    /** A product that has become a variant since is found on the page of its group. */
    private static function asVariant(Connection $db, string $productId): ?array
    {
        $db->query("SELECT l.slug, p.code AS variant FROM erp_products p JOIN shop_listings l ON l.group_id = p.group_id AND l.status = 'published' WHERE p.id = :id AND p.deleted_at IS NULL AND p.is_active");
        $db->arrayBind([':id' => $productId]);
        $moved = $db->single();

        return $moved ? ['moved' => $moved] : null;
    }

    /** @return list<array> Like products(): others of the same category, or else of the same brand */
    public static function related(Connection $db, array $item, int $limit = 4): array
    {
        $set = match (true) {
            $item['category_id'] !== null => ['category_id' => $item['category_id']],
            $item['brand'] !== ''         => ['brands' => [$item['brand']]],
            default                       => ['slugs' => []],
        };

        return self::products($db, [$set + ['except' => $item['listing_id']]], 'popular', $limit);
    }

    private static function byPosition(array $values): callable
    {
        $position = array_flip($values);

        return static fn(string|int $a, string|int $b): int => ($position[$a] ?? PHP_INT_MAX) <=> ($position[$b] ?? PHP_INT_MAX);
    }
}
