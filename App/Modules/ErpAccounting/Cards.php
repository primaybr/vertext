<?php

declare(strict_types=1);

namespace App\Modules\ErpAccounting;

use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use Core\Model;

/** Figures for the ERP overview. */
final class Cards
{
    public static function all(): array
    {
        if (!Auth::can('erp.accounting.view')) {
            return [];
        }
        $orm     = new Model('erp_accounts');
        $today   = date('Y-m-d');
        $cash    = array_column($orm->select('id')->where('category', 'cash')->get() ?: [], 'id');
        $overdue = array_filter(Reports::openItems($orm->db, 'receivable', $today), static fn(array $item): bool => $item['days_overdue'] > 0 && Money::cmp($item['open'], '0') > 0);

        return [
            ['label' => 'Cash and bank', 'value' => Money::withSymbol(Money::add('0', ...array_values(array_intersect_key(Reports::balances($orm->db, null, $today), array_flip($cash))))), 'url' => '/admin/erp/accounting/cash'],
            ['label' => 'Overdue receivables', 'value' => Money::withSymbol(Money::add('0', ...array_column($overdue, 'open'))), 'url' => '/admin/erp/accounting/receivables'],
        ];
    }
}
