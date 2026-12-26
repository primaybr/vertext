<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\Auth;
use App\CMS\Money;
use App\CMS\Publication;
use App\CMS\Slug;
use App\CMS\Tx;
use App\Modules\Catalog\Details;
use App\Modules\Catalog\Products;
use Core\Database\Connection;
use Core\Model;
use Core\Utilities\Text\Str;

/** Selections of products with a page of their own: picked by hand, or whatever meets a rule. */
final class Collections
{
    public const MAX_PRODUCTS = 200;

    private const DEFAULTS = ['name' => '', 'slug' => '', 'description' => '', 'image_id' => null, 'position' => 0, 'is_published' => 1, 'rules' => null];

    /** @return list<array> In their order, with "products", how many of them visitors see */
    public static function list(Connection $db, bool $onlyPublished = false): array
    {
        $query = Model::on($db, 'shop_collections')->whereNull('deleted_at');
        $rows  = ($onlyPublished ? $query->where('is_published', 1) : $query)->orderBy('position', 'ASC')->orderBy('name', 'ASC')->get() ?: [];

        return array_map(static fn(array $row): array => $row + ['products' => Storefront::count($db, [self::set($row)])], $rows);
    }

    public static function bySlug(Connection $db, string $slug): ?array
    {
        return Model::on($db, 'shop_collections')->where('slug', $slug)->where('is_published', 1)->whereNull('deleted_at')->get(1) ?: null;
    }

    /** The conditions of a collection, for Storefront. */
    public static function set(array $collection): array
    {
        return $collection['rules'] === null ? ['collection_id' => $collection['id']] : Details::decode($collection['rules']);
    }

    /** The order its products have unless the visitor chooses another one, for Storefront::products(). */
    public static function sort(array $collection): string
    {
        return $collection['rules'] === null ? $collection['id'] : 'newest';
    }

    /**
     * Create a collection, or change an existing one.
     *
     * @param  array $data Columns; those left out keep their value. "rules" is null for one picked by hand, else a set as in
     *                     Storefront with category_id, brands, min, max or sale
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, ?string $id, array $data): string
    {
        Tx::require($db);
        $current = $id === null ? [] : self::find($db, $id);
        $row     = array_intersect_key($data, self::DEFAULTS) + array_intersect_key($current, self::DEFAULTS) + self::DEFAULTS;
        if ($row['name'] === '') {
            throw new \DomainException('The name is required.');
        }
        if ($row['position'] < 0 || $row['position'] > 9999) {
            throw new \DomainException('The order is a number from 0 to 9999.');
        }
        if ($row['image_id'] !== null) {
            Details::check($db, ['images' => [$row['image_id']]], ['images' => Details::json(array_filter([$current['image_id'] ?? null]))]);
        }
        if (is_array($row['rules'])) {
            $rules = array_filter(array_intersect_key($row['rules'], ['category_id' => 1, 'brands' => 1, 'min' => 1, 'max' => 1, 'sale' => 1]));
            if ($rules === []) {
                throw new \DomainException('Enter at least one condition for the products, or pick them by hand.');
            }
            if (isset($rules['category_id'])) {
                Products::checkChoice($db, 'erp_product_categories', 'category', $rules['category_id'], null);
            }
            if (isset($rules['min'], $rules['max']) && Money::cmp($rules['min'], $rules['max']) > 0) {
                throw new \DomainException('The lowest price is higher than the highest.');
            }
            $row['rules'] = Details::json($rules);
        }
        $row['is_published'] = $row['is_published'] ? 1 : 0;
        $row['slug']         = Slug::unique('shop_collections', Str::slug($row['slug']) ?: (Str::slug($row['name']) ?: 'collection'), $id, [], $db);
        if ($id === null) {
            $id = (string) Model::on($db, 'shop_collections')->save($row);
        } else {
            Model::on($db, 'shop_collections')->where('id', $id)->update($row);
        }
        self::changed($id);

        return $id;
    }

    /**
     * Put these products into a collection, in this order, instead of those it had.
     *
     * @param  list<string> $itemIds Products or groups of the catalogue
     * @throws \DomainException The message is meant for the user
     */
    public static function pick(Connection $db, string $id, array $itemIds): void
    {
        Tx::require($db);
        if (self::find($db, $id)['rules'] !== null) {
            throw new \DomainException('The products of this collection follow from its conditions.');
        }
        $itemIds = array_values(array_unique($itemIds));
        if (count($itemIds) > self::MAX_PRODUCTS) {
            throw new \DomainException('A collection can have at most ' . self::MAX_PRODUCTS . ' products picked by hand.');
        }
        $db->query('DELETE FROM shop_collection_items WHERE collection_id = :id');
        $db->arrayBind([':id' => $id]);
        $db->execute();
        foreach ($itemIds as $position => $itemId) {
            $listing = Listings::item($db, $itemId)['listing_id'] ?? throw new \DomainException('Choose products that are in the shop.');
            $db->query('INSERT INTO shop_collection_items (collection_id, listing_id, position) VALUES (:id, :listing, :position)');
            $db->arrayBind([':id' => $id, ':listing' => $listing, ':position' => $position]);
            $db->execute();
        }
        self::changed($id);
    }

    /** @return list<array{id: string, name: string}> The products picked by hand, also those that are not published now */
    public static function picked(Connection $db, string $id): array
    {
        $db->query(Items::sql() . 'SELECT i.id, i.name FROM shop_collection_items c JOIN shop_listings l ON l.id = c.listing_id JOIN items i ON i.id = l.item_id WHERE c.collection_id = :id ORDER BY c.position');
        $db->arrayBind([':id' => Products::uuid($id)]);

        return $db->resultSet() ?: [];
    }

    /** Move a collection to the trash. @return array The collection */
    public static function trash(Connection $db, string $id): array
    {
        Tx::require($db);
        $collection = self::find($db, $id);
        Model::on($db, 'shop_collections')->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()]);
        self::changed($id);

        return $collection;
    }

    /** @throws \DomainException The message is meant for the user */
    private static function find(Connection $db, string $id): array
    {
        return Model::on($db, 'shop_collections')->where('id', Products::uuid($id))->whereNull('deleted_at')->get(1) ?: throw new \DomainException('This collection no longer exists.');
    }

    private static function changed(string $id): void
    {
        Tx::afterCommit(static fn() => Publication::changed('shop_collections', [$id]));
    }
}
