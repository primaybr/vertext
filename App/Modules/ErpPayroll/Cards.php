<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll;

use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use Core\Model;

/** Figures for the ERP overview. */
final class Cards
{
    public static function all(): array
    {
        if (!Auth::can('erp.payroll.view')) {
            return [];
        }
        $unpaid = (new Model('erp_pay_runs'))->select('net')->where('status', 'posted')->whereRaw("NOT EXISTS (SELECT 1 FROM erp_pay_payments p WHERE p.run_id = erp_pay_runs.id AND p.status = 'posted')")->get() ?: [];

        return [['label' => 'Salaries to pay out', 'value' => Money::withSymbol(Money::add(...array_column($unpaid, 'net'))), 'url' => '/admin/erp/payroll']];
    }
}
