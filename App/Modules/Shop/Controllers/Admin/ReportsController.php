<?php

declare(strict_types=1);

namespace App\Modules\Shop\Controllers\Admin;

use App\Modules\Shop\Channels;
use App\Modules\Shop\Listings;
use App\Modules\Shop\Visits;

class ReportsController extends ShopController
{
    private const PERIODS  = [7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last 12 months'];
    private const PER_PAGE = 50;

    public function index(): void
    {
        $this->requirePermission('shop.view');
        $days     = isset(self::PERIODS[(int) $this->query('days')]) ? (int) $this->query('days') : 30;
        $rows     = Visits::report($this->connection(), date('Y-m-d', strtotime('-' . ($days - 1) . ' days')));
        $channels = array_values(array_filter(Channels::list($this->connection()), static fn(array $channel): bool => $channel['is_active'] || array_filter(array_column($rows, 'by_channel'), static fn(array $clicks): bool => isset($clicks[$channel['id']])) !== []));
        if ($this->query('export') === 'csv') {
            $this->csv('shop-visits-' . date('Ymd'), ['product', 'views', 'clicks', ...array_column($channels, 'name')], array_map(
                static fn(array $row): array => [$row['name'], $row['views'], $row['clicks'], ...array_map(static fn(array $channel): int => $row['by_channel'][$channel['id']] ?? 0, $channels)], $rows
            ));
        }
        $pager = $this->pager(count($rows), self::PER_PAGE);
        $todo  = [];
        foreach (['no-link', 'no-image', 'no-price', 'out'] as $filter) {
            $todo[$filter] = Listings::count($this->connection(), $filter);
        }
        $this->adminRender('modules/shop/admin/reports', [
            'rows' => array_slice($rows, $pager['offset'], self::PER_PAGE), 'channels' => $channels, 'days' => $days, 'periods' => self::PERIODS, 'todo' => $todo,
            'views' => array_sum(array_column($rows, 'views')), 'clicks' => array_sum(array_column($rows, 'clicks')),
            'totals' => array_map(static fn(array $channel): int => array_sum(array_map(static fn(array $row): int => $row['by_channel'][$channel['id']] ?? 0, $rows)), $channels),
        ] + $pager, 'Shop Reports', 'shop.reports');
    }
}
