<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory;

use App\Modules\Catalog\Products as Catalog;
use Core\Database\Connection;

/** The products of the catalogue together with their stock. Catalog\Products saves them. */
final class Products
{
    public const FILTERS = ['' => 'All', 'stock' => 'Goods', 'service' => 'Services', 'low' => 'Low stock', 'incomplete' => 'To complete', 'inactive' => 'Inactive'];

    private const FROM = 'FROM erp_products p JOIN erp_units u ON u.id = p.unit_id
        LEFT JOIN erp_product_categories c ON c.id = p.category_id LEFT JOIN erp_stock_totals t ON t.product_id = p.id WHERE p.deleted_at IS NULL';

    /** Goods at or below the level at which they should be ordered again. */
    public const LOW = "p.type = 'stock' AND p.is_active AND p.min_stock IS NOT NULL AND COALESCE(t.quantity, 0) <= p.min_stock";

    /** @return list<array> With unit, category_name, quantity, value and average_cost */
    public static function list(Connection $db, string $filter = '', string $search = '', string $categoryId = '', int $limit = 30, int $offset = 0): array
    {
        [$where, $binds] = self::where($filter, $search, $categoryId);
        $db->query('SELECT p.*, u.code AS unit, c.name AS category_name, COALESCE(t.quantity, 0) AS quantity, COALESCE(t.value, 0) AS value, COALESCE(t.average_cost, 0) AS average_cost,
            (' . self::LOW . ') AS is_low ' . self::FROM . $where . " ORDER BY p.name, p.code LIMIT {$limit} OFFSET {$offset}");
        $db->arrayBind($binds);

        return $db->resultSet() ?: [];
    }

    public static function count(Connection $db, string $filter = '', string $search = '', string $categoryId = ''): int
    {
        [$where, $binds] = self::where($filter, $search, $categoryId);
        $db->query('SELECT COUNT(*) AS n ' . self::FROM . $where);
        $db->arrayBind($binds);

        return (int) $db->single()['n'];
    }

    /** @return array{0: string, 1: array} */
    private static function where(string $filter, string $search, string $categoryId): array
    {
        [$where, $binds] = Catalog::where($filter, $search, $categoryId);

        return [$where . match ($filter) {
            'low'        => ' AND ' . self::LOW,
            'low-new'    => ' AND ' . self::LOW . ' AND p.low_announced_at IS NULL',
            'incomplete' => ' AND p.is_active AND p.purchase_price IS NULL', // entered without the ERP
            default      => '',
        }, $binds];
    }
}
