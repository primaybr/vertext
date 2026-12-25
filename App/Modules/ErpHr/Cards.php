<?php

declare(strict_types=1);

namespace App\Modules\ErpHr;

use App\CMS\Auth;
use Core\Model;

/** Figures for the ERP overview. */
final class Cards
{
    public static function all(): array
    {
        if (!Auth::can('erp.hr.view')) {
            return [];
        }
        $today = date('Y-m-d');

        return [
            ['label' => 'Employees', 'value' => (string) (int) Employees::query()->totalRows(), 'url' => '/admin/erp/hr'],
            ['label' => 'On leave today', 'value' => (string) (int) (new Model('erp_leaves'))->where('status', 'approved')->where('starts_on', $today, '<=')->where('ends_on', $today, '>=')->totalRows(), 'url' => '/admin/erp/hr/leave?filter=now'],
            ['label' => 'Contracts ending soon', 'value' => (string) (int) Employees::query('ending')->totalRows(), 'url' => '/admin/erp/hr?filter=ending'],
        ];
    }
}
