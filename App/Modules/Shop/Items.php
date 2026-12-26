<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\Modules\Catalog\Products;

/**
 * SQL for everything the shop can show, with the one rule for prices.
 *
 * An item is what customers see as one product: a product without variants, or a group of variants. An offer is
 * what they can buy: the product itself, or one variant. Purchase prices, costs and stock are left out on purpose.
 */
final class Items
{
    /**
     * Put this before a SELECT. It defines
     *
     *   items   id, kind (product or group), name, brand, category_id, description, specifications, images, options
     *   offers  item_id, product_id, code, name, option_values, images, weight, length, width, height,
     *           catalogue_price, own_price, regular, price, on_sale, sale_price, sale_from, sale_until
     *
     * "regular" is the price without a sale: that of the shop, else that of the catalogue as customers pay it, else
     * null. "price" is what applies now.
     */
    public static function sql(): string
    {
        $now       = "'" . date('Y-m-d H:i:s') . "'"; // sales follow the site's timezone, the database runs in UTC
        $catalogue = Products::priceSql('p');

        return "WITH items AS (
                SELECT p.id, 'product' AS kind, p.name, p.brand, p.category_id, p.description, p.specifications, p.images, CAST('[]' AS JSONB) AS options
                FROM erp_products p WHERE p.deleted_at IS NULL AND p.is_active AND p.group_id IS NULL
                UNION ALL
                SELECT g.id, 'group', g.name, g.brand, g.category_id, g.description, g.specifications, g.images, g.options FROM catalog_product_groups g WHERE g.deleted_at IS NULL
            ), amounts AS (
                SELECT COALESCE(p.group_id, p.id) AS item_id, p.id AS product_id, p.code, p.name, p.option_values, p.images, p.weight, p.length, p.width, p.height,
                    {$catalogue} AS catalogue_price, s.price AS own_price, COALESCE(s.price, NULLIF({$catalogue}, 0)) AS regular, s.sale_price, s.sale_from, s.sale_until
                FROM erp_products p LEFT JOIN shop_prices s ON s.product_id = p.id WHERE p.deleted_at IS NULL AND p.is_active
            ), offers AS (
                SELECT a.*, CASE WHEN a.on_sale THEN a.sale_price ELSE a.regular END AS price
                FROM (SELECT amounts.*, COALESCE(sale_price < regular AND (sale_from IS NULL OR sale_from <= {$now}) AND (sale_until IS NULL OR sale_until > {$now}), FALSE) AS on_sale FROM amounts) a
            ) ";
    }

    /** SQL: the offers of each item in one row, as the shop shows them in lists. @param string $from Which ones, as "offers o" */
    public static function summary(string $from = 'offers o'): string
    {
        return "(SELECT o.item_id, COUNT(*) AS variants, MIN(o.price) AS price, MAX(o.price) AS price_to, (ARRAY_AGG(o.regular ORDER BY o.price, o.code))[1] AS regular,
                BOOL_OR(o.on_sale) AS on_sale, (ARRAY_AGG(o.images ORDER BY o.price, o.code) FILTER (WHERE o.images <> CAST('[]' AS JSONB)))[1] AS images
            FROM {$from} GROUP BY o.item_id)";
    }

    /** SQL: the images of an item, or those of its first variant that has any */
    public const IMAGES = "CASE WHEN i.images <> CAST('[]' AS JSONB) THEN i.images ELSE COALESCE(o.images, CAST('[]' AS JSONB)) END";
}
