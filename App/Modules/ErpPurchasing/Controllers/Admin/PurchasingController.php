<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing\Controllers\Admin;

use App\Modules\ErpInventory\Controllers\Admin\TradeController;

abstract class PurchasingController extends TradeController
{
    protected const URL = '/admin/erp/purchasing';

    protected string $module = 'erp-purchasing';
}
