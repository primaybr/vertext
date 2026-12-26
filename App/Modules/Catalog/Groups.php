<?php

declare(strict_types=1);

namespace App\Modules\Catalog;

use App\CMS\Auth;
use App\CMS\Slug;
use App\CMS\Tx;
use Core\Database\Connection;
use Core\Model;
use Core\Utilities\Text\Str;

/**
 * Products with variants: a group has options such as size and colour, and every variant is an ordinary
 * product with one value of each. Name, category and brand of a variant come from its group.
 */
final class Groups
{
    public const MAX_OPTIONS  = 3;
    public const MAX_VARIANTS = 100;

    /** Together the name of a variant has at most 200 characters, as many as a product */
    public const MAX_NAME  = 100;
    public const MAX_VALUE = 30;

    private const DEFAULTS = ['name' => '', 'description' => '', 'brand' => '', 'category_id' => null, 'options' => '[]', 'specifications' => '[]', 'images' => '[]'];

    /** @return list<array> With category_name and variants, the number of them */
    public static function list(Connection $db, string $search = '', int $limit = 30, int $offset = 0): array
    {
        [$where, $binds] = self::where($search);
        $db->query('SELECT g.*, c.name AS category_name, (SELECT COUNT(*) FROM erp_products p WHERE p.group_id = g.id AND p.deleted_at IS NULL) AS variants
            FROM catalog_product_groups g LEFT JOIN erp_product_categories c ON c.id = g.category_id' . $where . " ORDER BY g.name LIMIT {$limit} OFFSET {$offset}");
        $db->arrayBind($binds);

        return $db->resultSet() ?: [];
    }

    public static function count(Connection $db, string $search = ''): int
    {
        [$where, $binds] = self::where($search);
        $db->query('SELECT COUNT(*) AS n FROM catalog_product_groups g' . $where);
        $db->arrayBind($binds);

        return (int) $db->single()['n'];
    }

    /** @return list<array> The variants of a group as products with "values", in the order of its options */
    public static function variants(Connection $db, array $group): array
    {
        $options = Details::decode($group['options']);
        $db->query('SELECT p.*, u.code AS unit FROM erp_products p JOIN erp_units u ON u.id = p.unit_id WHERE p.group_id = :group AND p.deleted_at IS NULL');
        $db->arrayBind([':group' => $group['id']]);

        $variants = [];
        foreach ($db->resultSet() ?: [] as $product) {
            $product['group_options'] = $group['options'];
            $values = self::values($product);
            $sort   = [];
            foreach ($options as $option) {
                $sort[] = (int) array_search($values[$option['name']] ?? '', $option['values'], true);
            }
            $variants[] = $product + ['values' => $values, 'sort' => $sort];
        }
        usort($variants, static fn(array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return $variants;
    }

    /**
     * The options of a variant in the order of its group; the database does not keep it. None for other products.
     *
     * @param  array $product With group_options, as in a row of Products::list()
     * @return array<string, string>
     */
    public static function values(array $product): array
    {
        $values = Details::decode($product['option_values'] ?? null);
        $order  = array_flip(array_column(Details::decode($product['group_options'] ?? null), 'name'));

        return array_replace(array_intersect_key($order, $values), $values);
    }

    /**
     * Create a group, or change an existing one together with its variants.
     *
     * @param  array $data Columns; those left out keep their value. "options" is a list of ['name' => ..., 'values' => [...]]
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, ?string $id, array $data): string
    {
        Tx::require($db);
        $current = $id === null ? null : self::lock($db, $id);
        $columns = array_intersect_key($data, self::DEFAULTS);
        $group   = $columns + ($current ?? self::DEFAULTS);

        if ($group['name'] === '') {
            throw new \DomainException('The name is required.');
        }
        if (mb_strlen($group['name']) > self::MAX_NAME) {
            throw new \DomainException('The name of a product with variants can have at most ' . self::MAX_NAME . ' characters, because the options are added to it.');
        }
        $twin = self::byName($db, $group['name']);
        if ($twin !== null && $twin['id'] !== $id) {
            throw new \DomainException('There is already a product with variants with this name.');
        }
        if ($group['category_id'] !== null) {
            Products::checkChoice($db, 'erp_product_categories', 'category', $group['category_id'], $current['category_id'] ?? null);
        }
        $columns = Details::check($db, $columns, $current) + $columns;
        $renamed = [];
        if (isset($columns['options'])) {
            $options            = self::checkOptions(is_string($columns['options']) ? Details::decode($columns['options']) : $columns['options']);
            $renamed            = $current === null ? [] : self::renamed(Details::decode($current['options']), $options);
            $columns['options'] = Details::json($options);
        }
        if ($current === null) {
            return (string) Model::on($db, 'catalog_product_groups')->save($columns);
        }

        Model::on($db, 'catalog_product_groups')->where('id', $id)->update($columns);
        // Those in the trash too, so that they still fit when they come back
        $db->query('SELECT id, name, deleted_at, option_values FROM erp_products WHERE group_id = :group ORDER BY id FOR UPDATE');
        $db->arrayBind([':group' => $id]);
        foreach ($db->resultSet() ?: [] as $variant) {
            $values = [];
            foreach (Details::decode($variant['option_values']) as $name => $value) {
                $values[$renamed[$name] ?? $name] = $value;
            }
            try {
                self::checkValues(Details::decode($columns['options'] ?? $current['options']), $values);
            } catch (\DomainException) {
                throw new \DomainException("\"{$variant['name']}\"" . ($variant['deleted_at'] === null ? '' : ' in the trash') . ' no longer fits these options. Change or delete that variant first.');
            }
            if ($variant['deleted_at'] === null) {
                Products::save($db, $variant['id'], ['option_values' => $values]);
            } elseif ($renamed !== []) {
                Model::on($db, 'erp_products')->where('id', $variant['id'])->update(['option_values' => Details::json($values)]);
            }
        }

        return $id;
    }

    /**
     * Add variants that are not there yet.
     *
     * @param  list<array<string, string>> $combinations Option name => value
     * @param  array  $data   Columns all of them get, such as unit and price
     * @param  string $prefix Codes become PREFIX-M-RED; without it they are numbers
     * @throws \DomainException The message is meant for the user
     */
    public static function generate(Connection $db, string $id, array $combinations, array $data, string $prefix = ''): int
    {
        Tx::require($db);
        self::lock($db, $id);
        if ($combinations === []) {
            throw new \DomainException('Choose at least one variant.');
        }
        foreach ($combinations as $values) {
            $code = $prefix === '' ? '' : Slug::code(implode('-', [$prefix, ...array_map(static fn(string $v): string => Str::slug($v) ?: 'X', array_values($values))]));
            if (strlen($code) > 40) {
                throw new \DomainException("The code {$code} is longer than 40 characters. Use a shorter beginning.");
            }
            if ($code !== '' && Model::on($db, 'erp_products')->select('id')->where('code', $code)->get(1)) {
                throw new \DomainException("The code {$code} is already in use, or in the trash. Use another beginning.");
            }
            Products::save($db, null, ['code' => $code, 'group_id' => $id, 'option_values' => $values] + $data);
        }

        return count($combinations);
    }

    /** @return list<array<string, string>> The combinations of options there is no variant of yet */
    public static function missing(Connection $db, array $group): array
    {
        $all = [[]];
        foreach (Details::decode($group['options']) as $option) {
            $next = [];
            foreach ($all as $values) {
                foreach ($option['values'] as $value) {
                    $next[] = $values + [$option['name'] => $value];
                }
            }
            $all = $next;
        }
        $key   = static function (array $values): string {
            ksort($values, SORT_STRING);

            return Details::json($values);
        };
        $there = array_map($key, array_column(self::variants($db, $group), 'values'));

        return array_values(array_filter($all, static fn(array $values): bool => !in_array($key($values), $there, true)));
    }

    /**
     * Make an existing product a variant. It keeps its code, price and stock, and gets the name of the group.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function attach(Connection $db, string $id, string $productId, array $values): void
    {
        Tx::require($db);
        self::lock($db, $id);
        $product = Model::on($db, 'erp_products')->select('group_id')->where('id', Products::uuid($productId))->whereNull('deleted_at')->get(1);
        if (!$product) {
            throw new \DomainException('Choose a product.');
        }
        if ($product['group_id'] !== null) {
            throw new \DomainException('This product is a variant already.');
        }
        Products::save($db, $productId, ['group_id' => $id, 'option_values' => $values]);
    }

    /** Delete a group. Its variants stay as separate products. @return array The group */
    public static function trash(Connection $db, string $id): array
    {
        Tx::require($db);
        $group = self::lock($db, $id);
        $db->query('SELECT id, deleted_at FROM erp_products WHERE group_id = :group ORDER BY id FOR UPDATE');
        $db->arrayBind([':group' => $id]);
        foreach ($db->resultSet() ?: [] as $variant) {
            if ($variant['deleted_at'] === null) {
                Products::save($db, $variant['id'], ['group_id' => null]);
            } else {
                Model::on($db, 'erp_products')->where('id', $variant['id'])->update(['group_id' => null, 'option_values' => null]);
            }
        }
        Model::on($db, 'catalog_product_groups')->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()]);

        return $group;
    }

    /**
     * What a variant takes from its group.
     *
     * @return array Columns of erp_products
     * @throws \DomainException The message is meant for the user
     */
    public static function shared(Connection $db, string $id, array $values, ?string $productId): array
    {
        $group  = self::lock($db, $id, 'SHARE');
        $values = self::checkValues(Details::decode($group['options']), $values);
        $twins  = Model::on($db, 'erp_products')->select('id, name')->where('group_id', $id)->whereNull('deleted_at')->whereRaw('option_values = CAST(:values AS JSONB)', [':values' => Details::json($values)])->get() ?: [];
        foreach ($twins as $twin) {
            if ($twin['id'] !== $productId) {
                throw new \DomainException("There is already a variant \"{$twin['name']}\".");
            }
        }
        if (Model::on($db, 'erp_products')->where('group_id', $id)->where('id', Products::uuid($productId), '!=')->whereNull('deleted_at')->totalRows() >= self::MAX_VARIANTS) {
            throw new \DomainException('A product can have at most ' . self::MAX_VARIANTS . ' variants.');
        }

        return [
            'name' => $group['name'] . ' - ' . implode(' / ', $values), 'category_id' => $group['category_id'], 'brand' => $group['brand'],
            'group_id' => $id, 'option_values' => Details::json($values),
        ];
    }

    /**
     * Options as typed: a name, and one value per line.
     *
     * @param  list<array{0: string, 1: string}> $rows
     * @return list<array{name: string, values: list<string>}>
     */
    public static function options(array $rows): array
    {
        $options = [];
        foreach ($rows as [$name, $text]) {
            $values = array_values(array_filter(array_map(trim(...), preg_split('/\R|;/u', $text) ?: []), static fn(string $value): bool => $value !== ''));
            if (trim($name) !== '' || $values !== []) {
                $options[] = ['name' => trim($name), 'values' => $values];
            }
        }

        return $options;
    }

    public static function byName(Connection $db, string $name): ?array
    {
        return Model::on($db, 'catalog_product_groups')->whereRaw('LOWER(name) = LOWER(:name)', [':name' => $name])->whereNull('deleted_at')->get(1) ?: null;
    }

    /** @throws \DomainException The message is meant for the user */
    private static function checkOptions(array $options): array
    {
        if ($options === [] || count($options) > self::MAX_OPTIONS) {
            throw new \DomainException('Enter one to ' . self::MAX_OPTIONS . ' options, such as "Size" with the values S, M and L.');
        }
        $unique  = static fn(array $texts): bool => count(array_unique(array_map(mb_strtolower(...), $texts))) === count($texts);
        $product = 1;
        foreach ($options as $option) {
            foreach ([$option['name'], ...$option['values']] as $text) {
                if ($text === '' || mb_strlen($text) > self::MAX_VALUE || preg_match('/[;:\r\n]/', $text) === 1) {
                    throw new \DomainException("\"{$text}\": every option needs a name, and names and values can have at most " . self::MAX_VALUE . ' characters without ":" and ";".');
                }
            }
            if ($option['values'] === []) {
                throw new \DomainException("Enter the values of \"{$option['name']}\".");
            }
            if (!$unique($option['values'])) {
                throw new \DomainException("\"{$option['name']}\" has the same value twice.");
            }
            $product *= count($option['values']);
        }
        if (!$unique(array_column($options, 'name'))) {
            throw new \DomainException('Two options have the same name.');
        }
        if ($product > self::MAX_VARIANTS * 10) {
            throw new \DomainException('These are too many combinations. Split the product into several.');
        }

        return $options;
    }

    /** @return array<string, string> The values in the order of the options */
    private static function checkValues(array $options, array $values): array
    {
        $checked = [];
        foreach ($options as $option) {
            $value = $values[$option['name']] ?? '';
            if (!in_array($value, $option['values'], true)) {
                throw new \DomainException("Choose a value for \"{$option['name']}\".");
            }
            $checked[$option['name']] = $value;
        }
        if (array_diff_key($values, $checked) !== []) {
            throw new \DomainException('"' . array_key_first(array_diff_key($values, $checked)) . '" is not an option of this product.');
        }

        return $checked;
    }

    /** Options that have another name now: as many are new as are gone. @return array<string, string> Old => new */
    private static function renamed(array $before, array $after): array
    {
        [$old, $new] = [array_column($before, 'name'), array_column($after, 'name')];
        [$gone, $added] = [array_diff($old, $new), array_diff($new, $old)];

        return count($gone) === count($added) ? array_combine($gone, $added) : [];
    }

    /** @throws \DomainException When it is missing or in the trash */
    private static function lock(Connection $db, string $id, string $for = 'UPDATE'): array
    {
        $db->query("SELECT * FROM catalog_product_groups WHERE id = :id AND deleted_at IS NULL FOR {$for}");
        $db->arrayBind([':id' => Products::uuid($id)]);

        return $db->single() ?: throw new \DomainException('This product with variants no longer exists.');
    }

    /** @return array{0: string, 1: array} */
    private static function where(string $search): array
    {
        return $search === '' ? [' WHERE g.deleted_at IS NULL', []] : [' WHERE g.deleted_at IS NULL AND CONCAT_WS(\' \', g.name, g.brand) ILIKE :search', [':search' => '%' . addcslashes($search, '%_\\') . '%']];
    }
}
