<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\Modules\Catalog\Products;
use Core\Database\Connection;

/** How often products are seen, and how often visitors go on to a marketplace. Only totals per day, nothing about the visitor. */
final class Visits
{
    /** Count one view of a product, or with $channelId one click on a marketplace button. What visitors cannot see is not counted. @return bool Whether it was counted */
    public static function count(Connection $db, string $listingId, string $channelId = ''): bool
    {
        $db->query("INSERT INTO shop_visits (day, listing_id, channel_id)
            SELECT CAST(:day AS DATE), l.id, c.id FROM shop_listings l LEFT JOIN shop_channels c ON c.id = :channel AND c.is_active
            WHERE l.id = :listing AND l.status = 'published'" . ($channelId === '' ? '' : ' AND EXISTS (SELECT 1 FROM shop_channel_links k WHERE k.listing_id = l.id AND k.channel_id = c.id)') . "
            ON CONFLICT (day, listing_id, COALESCE(channel_id, '00000000-0000-0000-0000-000000000000')) DO UPDATE SET total = shop_visits.total + 1");
        $db->arrayBind([':day' => date('Y-m-d'), ':listing' => Products::uuid($listingId), ':channel' => Products::uuid($channelId)]);
        $db->execute();

        return $db->rowCount() === 1;
    }

    /**
     * @return list<array{listing_id: string, id: string, name: string, slug: string, status: string, views: int, clicks: int, by_channel: array<string, int>}> Most clicks first
     */
    public static function report(Connection $db, string $since): array
    {
        $db->query('SELECT v.listing_id, l.item_id AS id, l.slug, l.status, COALESCE(p.name, g.name) AS name, v.channel_id, SUM(v.total) AS total
            FROM shop_visits v JOIN shop_listings l ON l.id = v.listing_id LEFT JOIN erp_products p ON p.id = l.product_id LEFT JOIN catalog_product_groups g ON g.id = l.group_id
            WHERE v.day >= :since GROUP BY v.listing_id, l.item_id, l.slug, l.status, p.name, g.name, v.channel_id');
        $db->arrayBind([':since' => $since]);
        $rows = [];
        foreach ($db->resultSet() ?: [] as $row) {
            $rows[$row['listing_id']] ??= array_diff_key($row, ['channel_id' => 1, 'total' => 1]) + ['views' => 0, 'clicks' => 0, 'by_channel' => []];
            if ($row['channel_id'] === null) {
                $rows[$row['listing_id']]['views'] = (int) $row['total'];
            } else {
                $rows[$row['listing_id']]['by_channel'][$row['channel_id']] = (int) $row['total'];
                $rows[$row['listing_id']]['clicks']                        += (int) $row['total'];
            }
        }
        usort($rows, static fn(array $a, array $b): int => [$b['clicks'], $b['views'], $a['name']] <=> [$a['clicks'], $a['views'], $b['name']]);

        return $rows;
    }
}
