<?php

declare(strict_types=1);

namespace App\Modules\Catalog;

use App\CMS\Auth;
use App\CMS\ModuleLoader;
use App\CMS\Money;
use App\CMS\Tx;
use Core\Database\Connection;
use Core\Model;

/**
 * Goods and services.
 *
 * Another module can add columns of its own to erp_products. It names its handlers under
 * "catalog" in module.json, all of them optional:
 *
 *   fields(array $product): array                 Fields for the form, as CrudController::ask() takes them
 *   input(callable $text): array                  Column => value from the posted form; $text reads a field
 *   check(Connection, array $product, array $data, ?array $current): array   Its columns to save, or a \DomainException
 *   number(Connection): string                    The next product code
 *   delete(Connection, array $product): void      Refuses with a \DomainException
 */
final class Products
{
    public const FILTERS = ['' => 'All', 'stock' => 'Goods', 'service' => 'Services', 'inactive' => 'Inactive'];

    private const DEFAULTS = ['code' => '', 'name' => '', 'type' => 'stock', 'unit_id' => null, 'category_id' => null, 'barcode' => '', 'description' => '', 'sales_price' => '0', 'is_active' => 1];

    private const FROM = 'FROM erp_products p JOIN erp_units u ON u.id = p.unit_id LEFT JOIN erp_product_categories c ON c.id = p.category_id WHERE p.deleted_at IS NULL';

    /** @return list<array> With unit and category_name */
    public static function list(Connection $db, string $filter = '', string $search = '', string $categoryId = '', int $limit = 30, int $offset = 0): array
    {
        [$where, $binds] = self::where($filter, $search, $categoryId);
        $db->query('SELECT p.*, u.code AS unit, c.name AS category_name ' . self::FROM . $where . " ORDER BY p.name, p.code LIMIT {$limit} OFFSET {$offset}");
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

    /** Conditions on "erp_products p", each beginning with AND. @return array{0: string, 1: array} */
    public static function where(string $filter, string $search, string $categoryId): array
    {
        $where = match ($filter) {
            'stock', 'service' => " AND p.is_active AND p.type = '{$filter}'",
            'inactive' => ' AND NOT p.is_active',
            'active'   => ' AND p.is_active',
            default    => '',
        };
        $binds = [];
        if ($search !== '') {
            $where .= " AND CONCAT_WS(' ', p.code, p.name, p.barcode) ILIKE :search";
            $binds[':search'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        if (self::uuid($categoryId) === $categoryId) {
            $where .= ' AND p.category_id = :category';
            $binds[':category'] = $categoryId;
        }

        return [$where, $binds];
    }

    /**
     * Create a product, or change an existing one.
     *
     * @param  array $data Columns of erp_products; those left out keep their value, an empty code gets the next number
     * @return string Its id
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, ?string $id, array $data): string
    {
        Tx::require($db);
        $current = $id === null ? null : self::lock($db, $id);
        $columns = array_intersect_key($data, self::DEFAULTS);
        $product = $columns + ($current ?? self::DEFAULTS);

        if ($product['name'] === '') {
            throw new \DomainException('The name is required.');
        }
        if (!in_array($product['type'], ['stock', 'service'], true)) {
            throw new \DomainException('Choose goods or service.');
        }
        foreach (['unit_id' => ['erp_units', 'unit'], 'category_id' => ['erp_product_categories', 'category']] as $column => [$table, $label]) {
            if ($column === 'unit_id' || $product[$column] !== null) {
                self::checkChoice($db, $table, $label, $product[$column], $current[$column] ?? null);
            }
        }
        if (Money::cmp($product['sales_price'], '0') < 0) {
            throw new \DomainException('The sales price cannot be negative.');
        }
        if ($current !== null && $current['has_history'] && ($product['type'] !== $current['type'] || $product['unit_id'] !== $current['unit_id'])) {
            throw new \DomainException('This product has stock movements, so its type and unit cannot change. Create a new product instead.');
        }
        foreach (self::handlers('check') as $check) {
            $columns += $check($db, $product, $data, $current);
        }

        if ($current !== null) {
            if ($product['code'] === '') {
                unset($columns['code']);
            }
            Model::on($db, 'erp_products')->where('id', $id)->update($columns);

            return $id;
        }
        if ($product['code'] === '') {
            $columns['code'] = self::nextCode($db);
        }

        return (string) Model::on($db, 'erp_products')->save($columns);
    }

    /**
     * A value picked from a list has to be there. Something retired since may stay, but cannot be chosen anew.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function checkChoice(Connection $db, string $table, string $label, ?string $id, ?string $current): void
    {
        if (($id === null || $id !== $current) && !Model::on($db, $table)->where('id', self::uuid($id))->whereNull('deleted_at')->get(1)) {
            throw new \DomainException("Choose a {$label}.");
        }
    }

    /**
     * Move a product to the trash.
     *
     * @return array The product
     * @throws \DomainException The message is meant for the user
     */
    public static function trash(Connection $db, string $id): array
    {
        Tx::require($db);
        $product = self::lock($db, $id);
        foreach (self::handlers('delete') as $delete) {
            $delete($db, $product);
        }
        Model::on($db, 'erp_products')->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()]);

        return $product;
    }

    /** @return list<callable> What enabled modules add to products; see the top of this class */
    public static function handlers(string $name): array
    {
        $handlers = [];
        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            if (isset($manifest['catalog'][$name])) {
                $handlers[] = ModuleLoader::handler($slug, $manifest['catalog'][$name]);
            }
        }

        return $handlers;
    }

    /** @throws \DomainException When it is missing or in the trash */
    private static function lock(Connection $db, string $id): array
    {
        $db->query('SELECT * FROM erp_products WHERE id = :id AND deleted_at IS NULL FOR UPDATE');
        $db->arrayBind([':id' => self::uuid($id)]);

        return $db->single() ?: throw new \DomainException('This product no longer exists.');
    }

    private static function nextCode(Connection $db): string
    {
        $next = self::handlers('number')[0] ?? self::number(...);
        do {
            $code = $next($db);
        } while (Model::on($db, 'erp_products')->select('id')->where('code', $code)->get(1)); // somebody may have typed it before

        return $code;
    }

    /** One more than the highest number so far. The lock is released with the transaction. */
    private static function number(Connection $db): string
    {
        $db->query("SELECT pg_advisory_xact_lock(hashtext('catalog.product.code'))");
        $db->execute();
        $db->query("SELECT COALESCE(MAX(SUBSTRING(code FROM 2)::BIGINT), 0) + 1 AS n FROM erp_products WHERE code ~ '^P[0-9]{5,12}$'");

        return sprintf('P%05d', $db->single()['n']);
    }

    /** Something that is no id matches nothing, instead of failing in the database. */
    private static function uuid(?string $value): string
    {
        return preg_match('/^[a-f0-9\-]{36}$/D', (string) $value) === 1 ? $value : '00000000-0000-0000-0000-000000000000';
    }
}
