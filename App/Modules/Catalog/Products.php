<?php

declare(strict_types=1);

namespace App\Modules\Catalog;

use App\CMS\Auth;
use App\CMS\Currency;
use App\CMS\Hooks;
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
 *   csv(Connection): array                        Columns for the import and export, see Import::columns()
 *   price(string $alias): string                  SQL for what customers pay, such as the price with tax, see priceSql()
 *
 * Every change is announced once it is saved, as the event "catalog.product.changed" with
 * ['products' => [['id' => ..., 'code' => ..., 'action' => 'saved' or 'deleted'], ...]].
 */
final class Products
{
    public const FILTERS = ['' => 'All', 'stock' => 'Goods', 'service' => 'Services', 'inactive' => 'Inactive'];

    private const DEFAULTS = ['code' => '', 'name' => '', 'type' => 'stock', 'unit_id' => null, 'category_id' => null, 'barcode' => '', 'description' => '', 'sales_price' => '0', 'is_active' => 1,
        'brand' => '', 'weight' => null, 'length' => null, 'width' => null, 'height' => null, 'specifications' => '[]', 'images' => '[]', 'group_id' => null, 'option_values' => null];

    private const FROM = 'FROM erp_products p JOIN erp_units u ON u.id = p.unit_id LEFT JOIN catalog_product_groups g ON g.id = p.group_id LEFT JOIN erp_product_categories c ON c.id = p.category_id WHERE p.deleted_at IS NULL';

    /** @return list<array> With unit, category_name and group_name */
    public static function list(Connection $db, string $filter = '', string $search = '', string $categoryId = '', int $limit = 30, int $offset = 0, string $changedSince = ''): array
    {
        [$where, $binds] = self::where($filter, $search, $categoryId, $changedSince);
        $db->query('SELECT p.*, u.code AS unit, c.name AS category_name, g.name AS group_name, g.options AS group_options ' . self::FROM . $where . " ORDER BY p.name, p.code LIMIT {$limit} OFFSET {$offset}");
        $db->arrayBind($binds);

        return $db->resultSet() ?: [];
    }

    public static function count(Connection $db, string $filter = '', string $search = '', string $categoryId = '', string $changedSince = ''): int
    {
        [$where, $binds] = self::where($filter, $search, $categoryId, $changedSince);
        $db->query('SELECT COUNT(*) AS n ' . self::FROM . $where);
        $db->arrayBind($binds);

        return (int) $db->single()['n'];
    }

    /** @return array|null Like a row of list() */
    public static function find(Connection $db, string $id): ?array
    {
        $db->query('SELECT p.*, u.code AS unit, c.name AS category_name, g.name AS group_name, g.options AS group_options ' . self::FROM . ' AND p.id = :id');
        $db->arrayBind([':id' => self::uuid($id)]);

        return $db->single() ?: null;
    }

    /** Conditions on "erp_products p", each beginning with AND. @return array{0: string, 1: array} */
    public static function where(string $filter, string $search, string $categoryId, string $changedSince = ''): array
    {
        $where = match ($filter) {
            'stock', 'service' => " AND p.is_active AND p.type = '{$filter}'",
            'inactive' => ' AND NOT p.is_active',
            'active'   => ' AND p.is_active',
            'single'   => ' AND p.is_active AND p.group_id IS NULL',
            default    => '',
        };
        $binds = [];
        if ($search !== '') {
            $where .= " AND CONCAT_WS(' ', p.code, p.name, p.barcode, p.brand) ILIKE :search";
            $binds[':search'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        if (self::uuid($categoryId) === $categoryId) {
            $where .= ' AND p.category_id IN ' . Categories::WITHIN;
            $binds[':category'] = $categoryId;
        }
        if ($changedSince !== '') {
            $where .= ' AND p.updated_at >= :since';
            $binds[':since'] = $changedSince;
        }

        return [$where, $binds];
    }

    /**
     * Create a product, or change an existing one.
     *
     * @param  array $data Columns of erp_products; those left out keep their value, an empty code gets the next number.
     *                     "images" is a list of ids of media files, "specifications" a list of [name, value], and
     *                     "option_values" the option => value of a variant, whose name, category and brand its group decides
     * @return string Its id
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, ?string $id, array $data): string
    {
        Tx::require($db);
        $current = $id === null ? null : self::lock($db, $id);
        $columns = array_intersect_key($data, self::DEFAULTS);
        $columns = Details::check($db, $columns, $current) + $columns;
        $groupId = array_key_exists('group_id', $columns) ? $columns['group_id'] : ($current['group_id'] ?? null);
        if ($groupId !== null) {
            $values  = $columns['option_values'] ?? $current['option_values'] ?? [];
            $columns = Groups::shared($db, $groupId, is_string($values) ? Details::decode($values) : $values, $id) + $columns;
        } else {
            $columns['option_values'] = null;
        }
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
        if ($product['barcode'] !== '' && $product['barcode'] !== ($current['barcode'] ?? '')
            && ($twin = Model::on($db, 'erp_products')->select('name')->where('barcode', $product['barcode'])->whereNull('deleted_at')->get(1))) {
            throw new \DomainException("The barcode {$product['barcode']} belongs to \"{$twin['name']}\" already.");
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
            self::announce($id, $columns['code'] ?? $current['code'], 'saved');

            return $id;
        }
        if ($product['code'] === '') {
            $columns['code'] = self::nextCode($db);
        }
        $id = (string) Model::on($db, 'erp_products')->save($columns);
        self::announce($id, $columns['code'], 'saved');

        return $id;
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
        self::announce($id, $product['code'], 'deleted');

        return $product;
    }

    /** A product came back from the trash. A variant takes over what changed in its group meanwhile. */
    public static function restored(array $product): void
    {
        Tx::run(static fn(Connection $db): string => self::save($db, $product['id'], []));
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

    /**
     * SQL for the price customers pay today, rounded to the currency. The sales price, unless another module has more to
     * say: with the ERP it is without tax, which is added here.
     *
     * @param string $alias Of erp_products in the query
     */
    public static function priceSql(string $alias = 'p'): string
    {
        $handler = self::handlers('price')[0] ?? null;

        return $handler ? $handler($alias) : "ROUND({$alias}.sales_price, " . (int) Currency::current()['currency_decimals'] . ')';
    }

    private static function announce(string $id, string $code, string $action): void
    {
        Tx::collect('catalog.product.changed', ['id' => $id, 'code' => $code, 'action' => $action], static function (array $changes): void {
            Hooks::dispatch('catalog.product.changed', ['products' => array_values(array_column($changes, null, 'id'))]);
        });
    }

    /** @throws \DomainException When it is missing or in the trash */
    private static function lock(Connection $db, string $id): array
    {
        // The group first, as when a group is saved, so that two people never wait for each other
        $db->query('SELECT g.id FROM catalog_product_groups g WHERE g.id = (SELECT group_id FROM erp_products WHERE id = :id) FOR SHARE');
        $db->arrayBind([':id' => self::uuid($id)]);
        $db->single();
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
    public static function uuid(?string $value): string
    {
        return preg_match('/^[a-f0-9\-]{36}$/D', (string) $value) === 1 ? $value : '00000000-0000-0000-0000-000000000000';
    }
}
