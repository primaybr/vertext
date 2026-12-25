<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory;

use App\CMS\Auth;
use App\CMS\Hooks;
use App\Modules\ErpCore\Money;
use Core\Model;

/** Warnings for products that should be ordered again. */
final class LowStock
{
    /** Scheduled task: announce each product once, and again after its stock has recovered. */
    public static function announce(): void
    {
        $db = ($orm = new Model('erp_products'))->db;
        $db->query('UPDATE erp_products p SET low_announced_at = NULL WHERE low_announced_at IS NOT NULL
                    AND NOT EXISTS (SELECT 1 FROM erp_products q LEFT JOIN erp_stock_totals t ON t.product_id = q.id WHERE q.id = p.id AND ' . str_replace('p.', 'q.', Products::LOW) . ')');
        $db->execute();
        foreach (Products::list($db, 'low', '', '', 1000) as $product) {
            $claimed = $product['low_announced_at'] === null && $orm->where('id', $product['id'])->whereNull('low_announced_at')->update(['low_announced_at' => date('Y-m-d H:i:s')]) === 1;
            if ($claimed) {
                Hooks::dispatch('erp.stock.low', [
                    'id' => $product['id'], 'code' => $product['code'], 'name' => $product['name'], 'unit' => $product['unit'], 'quantity' => $product['quantity'], 'reorder_level' => $product['min_stock'],
                ]);
            }
        }
    }

    /** Figures for the ERP overview. */
    public static function cards(): array
    {
        if (!Auth::can('erp.inventory.view')) {
            return [];
        }
        $db    = (new Model('erp_stock_totals'))->db;
        $cards = [['label' => 'Products to reorder', 'value' => (string) Products::count($db, 'low'), 'url' => '/admin/erp/inventory?filter=low']];
        $db->query('SELECT COALESCE(SUM(value), 0) AS value FROM erp_stock_totals');

        return [...$cards, ['label' => 'Stock value', 'value' => Money::withSymbol($db->single()['value']), 'url' => '/admin/erp/inventory/value']];
    }
}
