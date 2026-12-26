<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Api;

use App\CMS\Site;
use App\Controllers\Api\V1\ScopedApiController;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Details;
use App\Modules\Catalog\Groups;
use App\Modules\Catalog\Products;
use Core\Model;

/** /api/v1/catalog/. What other modules add to a product, such as its purchase price, is never sent. */
final class CatalogController extends ScopedApiController
{
    public const READ = 'catalog.read';

    private const PRODUCT  = 'id, code, name, type, unit, category_id, category_name as category, brand, barcode, description, sales_price, weight, length, width, height, specifications, images, group_id, options, is_active, updated_at';
    private const GROUP    = 'id, name, category_id, category_name as category, brand, description, options, specifications, images, updated_at';
    private const CATEGORY = 'id, name, path, slug, parent_id, position, products, image';

    /** Filters: filter, search, category_id, changed_since */
    public function products(): void
    {
        $this->requireScope(self::READ);
        [$page, $perPage] = $this->pageParams();
        $db    = ($orm = new Model('erp_products'))->db;
        $where = [$this->choice('filter', ['active', ...array_filter(array_keys(Products::FILTERS))]) ?: 'active', $this->filter('search'), $this->checked('category_id', 'id'), $this->checked('changed_since', 'date')];
        $rows  = Products::list($db, $where[0], $where[1], $where[2], $perPage, ($page - 1) * $perPage, $where[3]);

        $this->paginated($this->present($rows), $page, $perPage, Products::count($db, ...$where));
    }

    public function product(string $id): void
    {
        $this->requireScope(self::READ);
        $product = Products::find(($orm = new Model('erp_products'))->db, $id) ?? $this->fail(404, 'Product not found.');

        $this->respond($this->present([$product])[0]);
    }

    /** Filters: search */
    public function groups(): void
    {
        $this->requireScope(self::READ);
        [$page, $perPage] = $this->pageParams();
        $db     = ($orm = new Model('catalog_product_groups'))->db;
        $search = $this->filter('search');

        $this->paginated(array_map(self::group(...), $this->withImages(Groups::list($db, $search, $perPage, ($page - 1) * $perPage))), $page, $perPage, Groups::count($db, $search));
    }

    public function showGroup(string $id): void
    {
        $this->requireScope(self::READ);
        $orm   = new Model('catalog_product_groups');
        $group = $orm->select('catalog_product_groups.*, c.name AS category_name')->join('erp_product_categories c', 'c.id = catalog_product_groups.category_id', 'LEFT')
            ->where('catalog_product_groups.id', $id)->whereNull('catalog_product_groups.deleted_at')->get(1) ?: $this->fail(404, 'Not found.');
        $variants = array_map(static fn(array $v): array => $v + ['category_name' => $group['category_name']], Groups::variants($orm->db, $group));

        $this->respond(self::group($this->withImages([$group])[0]) + ['variants' => $this->present($variants)]);
    }

    /** The whole tree, parents before their children. */
    public function categories(): void
    {
        $this->requireScope(self::READ);
        $tree = array_map(static fn(array $c): array => $c + ['images' => Details::json(array_filter([$c['image_id']]))], Categories::tree(($orm = new Model('erp_product_categories'))->db));

        $this->respond(array_map(static fn(array $c): array => self::pick(['products' => (int) $c['products'], 'position' => (int) $c['position'], 'image' => $c['images'][0] ?? null] + $c, self::CATEGORY), $this->withImages($tree)));
    }

    /** @param list<array> $products */
    private function present(array $products): array
    {
        return array_map(static fn(array $product): array => self::pick([
            'options'   => $product['group_id'] === null ? null : Groups::values($product), 'specifications' => self::specifications($product),
            'is_active' => (bool) $product['is_active'],
        ] + $product, self::PRODUCT), $this->withImages($products));
    }

    private static function group(array $group): array
    {
        return self::pick(['options' => Details::decode($group['options']), 'specifications' => self::specifications($group)] + $group, self::GROUP);
    }

    private static function specifications(array $row): array
    {
        return array_map(static fn(array $spec): array => ['name' => $spec[0], 'value' => $spec[1]], Details::decode($row['specifications']));
    }

    /** Images with complete addresses. */
    private function withImages(array $rows): array
    {
        $site = Site::url($this->baseUrl);

        return array_map(static fn(array $row): array => ['images' => array_map(static fn(array $p): array => self::pick($p, 'url, medium_url, thumbnail_url, alt'), $row['pictures'])] + $row, Details::withPictures($rows, $site));
    }
}
