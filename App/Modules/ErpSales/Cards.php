<?php

declare(strict_types=1);

namespace App\Modules\ErpSales;

use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use Core\Model;

/** Figures for the ERP overview. */
final class Cards
{
    public static function all(): array
    {
        if (!Auth::can('erp.sales.view')) {
            return [];
        }
        $orm = new Model('erp_sales_invoices');
        $orm->db->query("SELECT COALESCE(SUM(CASE WHEN kind = 'credit' THEN -net ELSE net END), 0) AS net FROM erp_sales_invoices WHERE status = 'posted' AND invoice_date >= :from AND invoice_date <= :today");
        $orm->db->arrayBind([':from' => date('Y-m-01'), ':today' => date('Y-m-d')]);
        $net = (string) $orm->db->single()['net'];

        return [
            ['label' => 'Invoiced this month', 'value' => Money::withSymbol($net), 'url' => '/admin/erp/sales/invoices'],
            ['label' => 'Open sales orders', 'value' => (string) (new Model('erp_sales_orders'))->where('status', 'confirmed')->totalRows(), 'url' => '/admin/erp/sales?status=confirmed'],
            ['label' => 'Quotes waiting for an answer', 'value' => (string) (new Model('erp_sales_orders'))->where('status', 'quoted')->totalRows(), 'url' => '/admin/erp/sales?status=quoted'],
        ];
    }
}
