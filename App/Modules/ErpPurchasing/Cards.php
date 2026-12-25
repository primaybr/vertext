<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing;

use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use Core\Model;

/** Figures for the ERP overview. */
final class Cards
{
    public static function all(): array
    {
        if (!Auth::can('erp.purchasing.view')) {
            return [];
        }
        $orm = new Model('erp_purchase_bills');
        $orm->db->query("SELECT COALESCE(SUM(x.open), 0) AS open FROM (SELECT " . Bills::OPEN . " AS open FROM erp_purchase_bills b WHERE b.status = 'posted' AND b.kind = 'bill' AND b.due_on < :today) x");
        $orm->db->arrayBind([':today' => date('Y-m-d')]);

        return [
            ['label' => 'Open purchase orders', 'value' => (string) (new Model('erp_purchase_orders'))->where('status', 'confirmed')->totalRows(), 'url' => '/admin/erp/purchasing?status=confirmed'],
            ['label' => 'Overdue supplier bills', 'value' => Money::withSymbol((string) $orm->db->single()['open']), 'url' => '/admin/erp/purchasing/bills?filter=overdue'],
        ];
    }
}
