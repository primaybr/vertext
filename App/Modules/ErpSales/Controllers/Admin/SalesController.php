<?php

declare(strict_types=1);

namespace App\Modules\ErpSales\Controllers\Admin;

use App\Modules\ErpInventory\Controllers\Admin\TradeController;

abstract class SalesController extends TradeController
{
    protected const URL = '/admin/erp/sales';

    protected string $module = 'erp-sales';
}
