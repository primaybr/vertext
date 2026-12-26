<?php

declare(strict_types=1);

namespace App\Modules\Catalog;

use App\CMS\Slug;
use App\CMS\Tx;
use Core\Database\Connection;
use Core\Model;
use Core\Utilities\Text\Str;

/** The categories of products, as a tree. */
final class Categories
{
    /** Between the names of a path, such as "Clothing > Shirts" */
    public const SEPARATOR = ' > ';

    /** SQL: the ids of the category :category and everything below it */
    public const WITHIN = '(WITH RECURSIVE below AS (SELECT CAST(:category AS UUID) AS id UNION SELECT c.id FROM erp_product_categories c JOIN below ON c.parent_id = below.id) SELECT id FROM below)';

    private const DEFAULTS = ['name' => '', 'parent_id' => null, 'slug' => '', 'image_id' => null, 'position' => 0];

    /** @return list<array> Parents before their children, each with depth, path, and the number of its own products */
    public static function tree(Connection $db): array
    {
        $db->query('SELECT c.*, (SELECT COUNT(*) FROM erp_products p WHERE p.category_id = c.id AND p.deleted_at IS NULL) AS products FROM erp_product_categories c ORDER BY c.position, c.name');
        $children = [];
        foreach ($db->resultSet() ?: [] as $row) {
            $children[$row['parent_id'] ?? ''][] = $row;
        }

        return self::below($children, '', '', 0);
    }

    /** @return array<string, string> Id => path */
    public static function options(Connection $db): array
    {
        return array_column(self::tree($db), 'path', 'id');
    }

    /**
     * Create a category, or change an existing one.
     *
     * @param  array $data Columns; those left out keep their value. An empty slug is made from the name
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, ?string $id, array $data): string
    {
        self::lock($db);
        $tree    = array_column(self::tree($db), null, 'id');
        $current = $id === null ? null : ($tree[$id] ?? throw new \DomainException('This category no longer exists.'));
        $row     = array_intersect_key($data, self::DEFAULTS) + array_intersect_key($current ?? [], self::DEFAULTS) + self::DEFAULTS;

        if ($row['name'] === '') {
            throw new \DomainException('The name is required.');
        }
        if (str_contains($row['name'], '>')) {
            throw new \DomainException('The name cannot contain ">", which separates the levels of a path.');
        }
        if ($row['parent_id'] !== null && !isset($tree[$row['parent_id']])) {
            throw new \DomainException('Choose a category to put it in.');
        }
        for ($above = $row['parent_id']; $above !== null; $above = $tree[$above]['parent_id']) {
            if ($above === $id) {
                throw new \DomainException('A category cannot be inside itself.');
            }
        }
        foreach ($tree as $other) {
            if ($other['id'] !== $id && $other['parent_id'] === $row['parent_id'] && mb_strtolower($other['name']) === mb_strtolower($row['name'])) {
                throw new \DomainException('There is already a category with this name.');
            }
        }
        if ($row['position'] < 0 || $row['position'] > 9999) {
            throw new \DomainException('The order is a number from 0 to 9999.');
        }
        if ($row['image_id'] !== null) {
            Details::check($db, ['images' => [$row['image_id']]], ['images' => Details::json(array_filter([$current['image_id'] ?? null]))]);
        }
        $row['slug'] = Slug::unique('erp_product_categories', Str::slug($row['slug']) ?: (Str::slug($row['name']) ?: 'category'), $id, [], $db);

        if ($id === null) {
            return (string) Model::on($db, 'erp_product_categories')->save($row);
        }
        Model::on($db, 'erp_product_categories')->where('id', $id)->update($row);

        return $id;
    }

    /** @throws \DomainException The message is meant for the user */
    public static function delete(Connection $db, string $id): void
    {
        self::lock($db);
        if (Model::on($db, 'erp_products')->select('id')->where('category_id', $id)->get(1)) {
            throw new \DomainException('There are products in this category, or in the trash. Move them to another one first.');
        }
        if (Model::on($db, 'catalog_product_groups')->select('id')->where('category_id', $id)->get(1)) {
            throw new \DomainException('There are products with variants in this category, or in the trash. Move them to another one first.');
        }
        if (Model::on($db, 'erp_product_categories')->select('id')->where('parent_id', $id)->get(1)) {
            throw new \DomainException('There are categories inside this one. Move or delete them first.');
        }
        Model::on($db, 'erp_product_categories')->where('id', $id)->delete();
    }

    /**
     * The category with this path. What is missing of it is added.
     *
     * @param  array<string, string> $known Path in small letters => id; filled as paths are looked up
     * @throws \DomainException The message is meant for the user
     */
    public static function byPath(Connection $db, string $path, array &$known): string
    {
        if ($known === []) {
            foreach (self::options($db) as $id => $existing) {
                $known[mb_strtolower($existing)] = $id;
            }
        }
        $parent = null;
        $sofar  = '';
        foreach (array_filter(array_map(trim(...), explode('>', $path)), static fn(string $name): bool => $name !== '') as $name) {
            if (mb_strlen($name) > 100) {
                throw new \DomainException('The name of a category can have at most 100 characters.');
            }
            $sofar  = ($sofar === '' ? '' : $sofar . self::SEPARATOR) . mb_strtolower($name);
            $parent = $known[$sofar] ??= self::save($db, null, ['name' => $name, 'parent_id' => $parent]);
        }

        return $parent ?? throw new \DomainException('The category has no name.');
    }

    /** One change at a time, so that two people cannot put two categories into each other. */
    private static function lock(Connection $db): void
    {
        Tx::require($db);
        $db->query("SELECT pg_advisory_xact_lock(hashtext('catalog.categories'))");
        $db->execute();
    }

    private static function below(array $children, string $parent, string $path, int $depth): array
    {
        $list = [];
        foreach ($children[$parent] ?? [] as $row) {
            $row   += ['depth' => $depth, 'path' => ($path === '' ? '' : $path . self::SEPARATOR) . $row['name']];
            $list[] = $row;
            array_push($list, ...self::below($children, $row['id'], $row['path'], $depth + 1));
        }

        return $list;
    }
}
