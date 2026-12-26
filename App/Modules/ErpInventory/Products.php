<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory;

use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/** Goods kept in stock, and services, which are sold and bought without stock. */
final class Products
{
    public const SEQUENCE = 'product';

    public const FILTERS = ['' => 'All', 'stock' => 'Goods', 'service' => 'Services', 'low' => 'Low stock', 'inactive' => 'Inactive'];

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
        $where = match ($filter) {
            'stock', 'service' => " AND p.is_active AND p.type = '{$filter}'",
            'low'      => ' AND ' . self::LOW,
            'low-new'  => ' AND ' . self::LOW . ' AND p.low_announced_at IS NULL',
            'inactive' => ' AND NOT p.is_active',
            'active'   => ' AND p.is_active',
            default    => '',
        };
        $binds = [];
        if ($search !== '') {
            $where .= " AND CONCAT_WS(' ', p.code, p.name, p.barcode) ILIKE :search";
            $binds[':search'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        if (preg_match('/^[a-f0-9\-]{36}$/D', $categoryId) === 1) {
            $where .= ' AND p.category_id = :category';
            $binds[':category'] = $categoryId;
        }

        return [$where, $binds];
    }

    /**
     * Create a product, or change an existing one.
     *
     * @param  array $data Columns of erp_products; an empty code gets the next number
     * @return string Its id
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, ?string $id, array $data): string
    {
        Tx::require($db);
        $current = $id === null ? null : self::lock($db, $id);
        if ($data['name'] === '') {
            throw new \DomainException('The name is required.');
        }
        if (!in_array($data['type'], ['stock', 'service'], true)) {
            throw new \DomainException('Choose goods or service.');
        }
        foreach (['unit_id' => ['erp_units', 'unit'], 'category_id' => ['erp_product_categories', 'category'], 'sales_tax_id' => ['erp_taxes', 'sales tax'], 'purchase_tax_id' => ['erp_taxes', 'purchase tax']] as $column => [$table, $label]) {
            $value = $data[$column] ?? null;
            if ($value === null && $column !== 'unit_id') {
                continue;
            }
            // Something retired since may stay, but cannot be chosen anew
            if ($value !== ($current[$column] ?? null) && !Model::on($db, $table)->where('id', self::uuid($value))->whereNull('deleted_at')->get(1)) {
                throw new \DomainException("Choose a {$label}.");
            }
        }
        foreach (['sales_price' => 'sales price', 'purchase_price' => 'purchase price'] as $column => $label) {
            if (Money::cmp($data[$column], '0') < 0) {
                throw new \DomainException("The {$label} cannot be negative.");
            }
        }
        if ($data['type'] === 'service') {
            $data['min_stock'] = null;
        }
        if ($data['min_stock'] !== null) {
            Stock::checkQuantity($db, $data['unit_id'], $data['min_stock']);
            if (Money::cmp($data['min_stock'], '0') <= 0) {
                throw new \DomainException('The reorder level has to be more than zero. Leave it empty for no warning.');
            }
        }

        if ($current !== null) {
            if (($data['type'] !== $current['type'] || $data['unit_id'] !== $current['unit_id']) && self::hasMoves($db, $id)) {
                throw new \DomainException('This product has stock movements, so its type and unit cannot change. Create a new product instead.');
            }
            if ($data['code'] === '') {
                $data['code'] = $current['code'];
            }
            if ($data['min_stock'] !== $current['min_stock']) {
                $data['low_announced_at'] = null;
            }
            Model::on($db, 'erp_products')->where('id', $id)->update($data);

            return $id;
        }
        while ($data['code'] === '') {
            $code = Sequence::next($db, self::SEQUENCE, date('Y-m-d'));
            if (!Model::on($db, 'erp_products')->select('id')->where('code', $code)->get(1)) { // somebody may have typed it before
                $data['code'] = $code;
            }
        }

        return (string) Model::on($db, 'erp_products')->save($data);
    }

    /** @throws \DomainException When it is missing or in the trash */
    public static function lock(Connection $db, string $id): array
    {
        $db->query('SELECT * FROM erp_products WHERE id = :id AND deleted_at IS NULL FOR UPDATE');
        $db->arrayBind([':id' => self::uuid($id)]);

        return $db->single() ?: throw new \DomainException('This product no longer exists.');
    }

    public static function hasMoves(Connection $db, string $id): bool
    {
        return (bool) Model::on($db, 'erp_stock_moves')->select('id')->where('product_id', $id)->get(1);
    }

    /** Something that is no id matches nothing, instead of failing in the database. */
    private static function uuid(?string $value): string
    {
        return preg_match('/^[a-f0-9\-]{36}$/D', (string) $value) === 1 ? $value : '00000000-0000-0000-0000-000000000000';
    }
}
