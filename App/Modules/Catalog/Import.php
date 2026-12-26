<?php

declare(strict_types=1);

namespace App\Modules\Catalog;

use App\CMS\Csv;
use App\CMS\Money;
use App\CMS\Slug;
use App\CMS\Tx;
use Core\Database\Connection;
use Core\Model;

/**
 * Products as a CSV file, in and out. A row with the code of a product changes it, any other row adds one.
 * Columns the file does not have stay as they are. Either every row is imported or none.
 */
final class Import
{
    /** Of a variant, "group" is the name it shares with the others, and "options" is like "Size: M; Colour: Red" */
    public const COLUMNS = [
        'code', 'name', 'group', 'options', 'type', 'unit', 'category', 'brand', 'barcode', 'description', 'sales_price',
        'weight', 'length', 'width', 'height', 'specifications', 'is_active',
    ];

    public const MAX_ROWS = 2000;

    private const STEP  = 500;
    private const TYPES = ['goods' => 'stock', 'stock' => 'stock', 'service' => 'service'];
    private const FLAGS = ['yes' => 1, 'y' => 1, '1' => 1, 'true' => 1, 'no' => 0, 'n' => 0, '0' => 0, 'false' => 0];

    /**
     * @return array{added: int, updated: int}
     * @throws \DomainException The message is meant for the user
     */
    public static function run(Connection $db, string $csv): array
    {
        Tx::require($db);
        $more   = self::columns($db);
        $rows   = Csv::read($csv, [...self::COLUMNS, ...array_keys($more)], 'name', self::MAX_ROWS, 'products');
        $units  = self::units($db);
        $paths  = $codes = $errors = [];
        $names  = self::names($db);
        $done   = ['added' => 0, 'updated' => 0];
        $groups = self::groups($db, $rows, $paths, $errors);

        foreach ($rows as $line => $row) {
            if (isset($errors[$line])) {
                continue;
            }
            try {
                $group = ($row['group'] ?? '') === '' ? null : $groups[mb_strtolower($row['group'])];
                $id    = self::match($db, $row, $group);
                if (($row['code'] ?? '') !== '' && isset($codes[strtoupper($row['code'])])) {
                    throw new \DomainException("The code {$row['code']} is also in row {$codes[strtoupper($row['code'])]}.");
                }
                $codes[strtoupper($row['code'] ?? '')] = $line;
                if ($id === null && $group === null && isset($names[mb_strtolower($row['name'])])) {
                    throw new \DomainException("There is already a product \"{$row['name']}\". Add its code to change it, or give this one another name.");
                }
                $data = self::data($db, $row, $id === null, $units, $paths);
                if ($group !== null) {
                    $data = ['group_id' => $group, 'option_values' => self::optionValues($row['options'] ?? '')] + $data;
                }
                foreach ($more as $column => $handlers) {
                    if (isset($row[$column])) {
                        $data += $handlers['import']($row[$column]);
                    }
                }
                Products::save($db, $id, $data);
                $names[mb_strtolower($row['name'])] = true;
                $done[$id === null ? 'added' : 'updated']++;
            } catch (\DomainException $e) {
                $errors[$line] = $e->getMessage();
            }
        }
        ksort($errors);
        Csv::refuse($errors);

        return $done;
    }

    /** All products with these filters, a row at a time, beginning with the names of the columns. */
    public static function export(Connection $db, string $filter = '', string $search = '', string $categoryId = ''): \Generator
    {
        $more       = self::columns($db);
        $categories = Categories::options($db);
        yield [...self::COLUMNS, ...array_keys($more)];
        for ($offset = 0; ; $offset += self::STEP) {
            $products = Products::list($db, $filter, $search, $categoryId, self::STEP, $offset);
            foreach ($products as $product) {
                $options = Groups::values($product);
                $row     = [
                    'group'     => (string) $product['group_name'], 'options' => self::optionText($options), 'type' => array_search($product['type'], self::TYPES, true),
                    'category'  => $categories[$product['category_id'] ?? ''] ?? '', 'specifications' => Details::text($product['specifications']),
                    'is_active' => $product['is_active'] ? 'yes' : 'no', 'sales_price' => Money::plain($product['sales_price']),
                ];
                foreach (array_keys(Details::MEASURES) as $column) {
                    $row[$column] = $product[$column] === null ? '' : Money::plain($product[$column]);
                }
                $row += $product;
                $line = array_map(static fn(string $column): string => (string) $row[$column], self::COLUMNS);
                foreach ($more as $handlers) {
                    $line[] = $handlers['export']($product);
                }
                yield $line;
            }
            if (count($products) < self::STEP) {
                return;
            }
        }
    }

    /**
     * Columns of other modules. Their handler "csv" returns, by name of the column:
     *   export(array $product): string   The text of the cell
     *   import(string $cell): array      Columns of erp_products to save, or a \DomainException
     *
     * @return array<string, array{export: callable, import: callable}>
     */
    public static function columns(Connection $db): array
    {
        return array_merge([], ...array_map(static fn(callable $handler): array => $handler($db), Products::handlers('csv')));
    }

    /** @param array<string, string> $options */
    public static function optionText(array $options): string
    {
        return implode('; ', array_map(static fn(string $name, string $value): string => "{$name}: {$value}", array_map(strval(...), array_keys($options)), $options));
    }

    /** @return array<string, string> @throws \DomainException */
    private static function optionValues(string $text): array
    {
        $values = [];
        foreach (array_filter(array_map(trim(...), explode(';', $text)), static fn(string $part): bool => $part !== '') as $part) {
            [$name, $value] = array_map(trim(...), explode(':', $part, 2)) + [1 => ''];
            if ($name === '' || $value === '') {
                throw new \DomainException('Write the options like "Size: M; Colour: Red".');
            }
            $values[$name] = $value;
        }

        return $values ?: throw new \DomainException('A row with a group needs its options, like "Size: M; Colour: Red".');
    }

    /**
     * Add the groups the file names, and to existing ones the values that are new.
     *
     * @return array<string, string> Name in small letters => id
     */
    private static function groups(Connection $db, array $rows, array &$paths, array &$errors): array
    {
        $found = [];
        foreach ($rows as $line => $row) {
            if (($row['group'] ?? '') === '') {
                continue;
            }
            $key = mb_strtolower($row['group']);
            try {
                $values = self::optionValues($row['options'] ?? '');
            } catch (\DomainException $e) {
                $errors[$line] = $e->getMessage();
                continue;
            }
            if (!isset($found[$key])) {
                $known       = Groups::byName($db, $row['group']);
                $found[$key] = ['line' => $line, 'row' => $row, 'id' => $known['id'] ?? null, 'options' => array_column(Details::decode($known['options'] ?? '[]'), 'values', 'name')];
            }
            if ($found[$key]['options'] === []) {
                $found[$key]['options'] = array_map(static fn(): array => [], $values);
            }
            foreach ($values as $name => $value) {
                if (isset($found[$key]['options'][$name]) && !in_array($value, $found[$key]['options'][$name], true)) {
                    $found[$key]['options'][$name][] = $value;
                }
            } // an option the group does not have is refused when the row is saved
        }

        $ids = [];
        foreach ($found as $key => $group) {
            $row  = $group['row'];
            $data = ['options' => array_map(static fn(string $name, array $values): array => ['name' => $name, 'values' => $values], array_map(strval(...), array_keys($group['options'])), $group['options'])];
            try {
                if (($row['category'] ?? '') !== '') {
                    $data['category_id'] = Categories::byPath($db, $row['category'], $paths);
                }
                if (($row['brand'] ?? '') !== '') {
                    $data['brand'] = self::short($row, 'brand', 100);
                }
                $ids[$key] = Groups::save($db, $group['id'], $data + ($group['id'] === null ? ['name' => $row['group']] : []));
            } catch (\DomainException $e) {
                $errors += [$group['line'] => $e->getMessage()];
                foreach ($rows as $line => $other) { // one message is enough
                    if (mb_strtolower($other['group'] ?? '') === $key) {
                        $errors += [$line => "See row {$group['line']}."];
                    }
                }
            }
        }

        return $ids;
    }

    /** The product a row is about, or null for a new one. */
    private static function match(Connection $db, array $row, ?string $group): ?string
    {
        if (($row['code'] ?? '') !== '') {
            $product = Model::on($db, 'erp_products')->select('id, deleted_at')->where('code', $row['code'])->get(1)
                ?: Model::on($db, 'erp_products')->select('id, deleted_at')->where('code', Slug::code($row['code']))->get(1);
            if ($product && $product['deleted_at'] !== null) {
                throw new \DomainException("The product {$row['code']} is in the trash. Restore it first, or delete it for good.");
            }

            return $product['id'] ?? null;
        }
        if ($group === null) {
            return null;
        }
        $values  = Details::json(self::optionValues($row['options'] ?? ''));
        $product = Model::on($db, 'erp_products')->select('id')->where('group_id', $group)->whereNull('deleted_at')->whereRaw('option_values = CAST(:values AS JSONB)', [':values' => $values])->get(1);

        return $product['id'] ?? null;
    }

    /** The columns of a product a row has. Empty cells clear what is optional and leave the rest alone. */
    private static function data(Connection $db, array $row, bool $isNew, array $units, array &$paths): array
    {
        $data = [];
        foreach (['name' => 200, 'brand' => 100, 'barcode' => 60, 'description' => 5000] as $column => $max) {
            if (isset($row[$column]) && ($column !== 'name' || $row['name'] !== '' || $isNew)) {
                $data[$column] = self::short($row, $column, $max);
            }
        }
        if ($isNew) {
            $data['code'] = ($row['code'] ?? '') === '' ? '' : Slug::code(self::short($row, 'code', 40));
        }
        foreach (['type' => self::TYPES, 'is_active' => self::FLAGS] as $column => $choices) {
            if (($row[$column] ?? '') !== '') {
                $data[$column] = $choices[strtolower($row[$column])] ?? throw new \DomainException("\"{$row[$column]}\" in the column {$column}: use " . implode(' or ', $column === 'type' ? ['goods', 'service'] : ['yes', 'no']) . '.');
            }
        }
        if (($row['unit'] ?? '') !== '') {
            $data['unit_id'] = $units[mb_strtolower($row['unit'])] ?? throw new \DomainException("There is no unit \"{$row['unit']}\". Add it under Catalog > Units first.");
        } elseif ($isNew) {
            $data['unit_id'] = $units['pcs'] ?? throw new \DomainException('Enter the unit.');
        }
        if (isset($row['category'])) {
            $data['category_id'] = $row['category'] === '' ? null : Categories::byPath($db, $row['category'], $paths);
        }
        if (($row['sales_price'] ?? '') !== '') {
            $data['sales_price'] = Money::parse($row['sales_price']);
        }
        foreach (array_keys(Details::MEASURES) as $column) {
            if (isset($row[$column])) {
                $data[$column] = $row[$column] === '' ? null : Money::parse($row[$column]);
            }
        }
        if (isset($row['specifications'])) {
            $data['specifications'] = Details::specifications($row['specifications']);
        }

        return $data;
    }

    private static function short(array $row, string $column, int $max): string
    {
        return mb_strlen($row[$column]) <= $max ? $row[$column] : throw new \DomainException("The column {$column} can have at most {$max} characters.");
    }

    /** @return array<string, string> Code and name in small letters => id */
    private static function units(Connection $db): array
    {
        $rows = Model::on($db, 'erp_units')->select('id, code, name')->whereNull('deleted_at')->get() ?: [];

        return array_change_key_case(array_column($rows, 'id', 'code') + array_column($rows, 'id', 'name'));
    }

    /** @return array<string, true> Names in small letters */
    private static function names(Connection $db): array
    {
        $db->query('SELECT name FROM erp_products WHERE deleted_at IS NULL');

        return array_fill_keys(array_map(static fn(array $row): string => mb_strtolower($row['name']), $db->resultSet() ?: []), true);
    }
}
