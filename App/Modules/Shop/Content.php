<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\I18n;
use Core\Database\Connection;
use Core\Model;

/** What the search and the sitemap find of the shop. */
final class Content
{
    /** @return list<array{id: string, title: string, body: string, url: string}> */
    public static function searchItems(Connection $db, array $ids): array
    {
        $db->query(Items::sql() . "SELECT l.id, l.slug, i.name, i.brand, i.description, (SELECT STRING_AGG(o.code, ' ' ORDER BY o.code) FROM offers o WHERE o.item_id = i.id) AS codes
            FROM shop_listings l JOIN items i ON i.id = l.item_id WHERE l.status = 'published'" . ($ids === [] ? '' : ' AND l.id = ANY(CAST(:ids AS UUID[]))'));
        $db->arrayBind($ids === [] ? [] : [':ids' => '{' . implode(',', $ids) . '}']);

        $shop = self::address('');

        return array_map(static fn(array $row): array => [
            'id' => $row['id'], 'title' => $row['name'], 'body' => htmlspecialchars("{$row['brand']} {$row['description']} {$row['codes']}"), 'url' => "{$shop}/product/{$row['slug']}",
        ], $db->resultSet() ?: []);
    }

    /** Products visitors may find now, whatever the index says. @return array{0: string, 1: array} */
    public static function visible(string $alias): array
    {
        return ["({$alias}.status = 'published' AND EXISTS (SELECT 1 FROM erp_products p WHERE p.deleted_at IS NULL AND p.is_active AND ((p.id = {$alias}.product_id AND p.group_id IS NULL) OR p.group_id = {$alias}.group_id)))", []];
    }

    /** @return list<array{loc: string, lastmod?: string, changefreq: string, priority: string}> */
    public static function sitemap(string $siteUrl): array
    {
        $db   = ($orm = new Model('shop_listings'))->db;
        $shop = self::address($siteUrl);
        $urls = [];
        $add  = static function (string $path, string $often, string $priority, ?string $changed = null) use (&$urls, $shop): void {
            $urls[] = ['loc' => $shop . $path] + ($changed === null ? [] : ['lastmod' => substr($changed, 0, 10)]) + ['changefreq' => $often, 'priority' => $priority];
        };
        $add('', 'daily', '0.9');
        $add('/products', 'daily', '0.8');
        foreach (Storefront::categories($db) as $category) {
            $add("/category/{$category['slug']}", 'weekly', '0.7');
        }
        foreach (Collections::list($db, true) as $collection) {
            if ($collection['products'] > 0) {
                $add("/collection/{$collection['slug']}", 'weekly', '0.7');
            }
        }
        $db->query("SELECT l.slug, GREATEST(l.updated_at, l.published_at, p.changed) AS changed FROM shop_listings l
            JOIN (SELECT COALESCE(group_id, id) AS item_id, MAX(updated_at) AS changed FROM erp_products WHERE deleted_at IS NULL AND is_active GROUP BY 1) p ON p.item_id = l.item_id
            WHERE l.status = 'published' ORDER BY l.published_at DESC");
        foreach ($db->resultSet() ?: [] as $row) {
            $add("/product/{$row['slug']}", 'weekly', '0.8', $row['changed']);
        }

        return $urls;
    }

    /** Address of the shop. The catalogue has one language, so it is that of the default language. */
    private static function address(string $siteUrl): string
    {
        return I18n::pathIn(I18n::getDefaultLocale(), $siteUrl, '/shop');
    }
}
