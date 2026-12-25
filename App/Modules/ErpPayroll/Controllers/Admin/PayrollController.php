<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll\Controllers\Admin;

use App\Modules\ErpCore\Money;
use App\Modules\ErpHr\Controllers\Admin\HrController;
use Core\Database\Connection;
use Core\Model;

/** What the payroll screens share. */
abstract class PayrollController extends HrController
{
    protected const URL = '/admin/erp/payroll';

    protected string $module = 'erp-payroll';

    protected function connection(): Connection
    {
        // Kept, because a connection goes back to the pool together with its Model
        static $orm;

        return ($orm ??= new Model('erp_pay_runs'))->db;
    }

    /** Go back to a list, because what was asked for does not exist. */
    protected function missing(string $list = ''): never
    {
        $this->flash('error', 'This no longer exists.');
        $this->redirect($this->baseUrl . self::URL . $list);
    }

    /** A posted number, or $empty when nothing was typed. */
    protected function number(string $field, ?string $empty = null): ?string
    {
        return $this->text($field, 30) === '' ? $empty : Money::parse($this->text($field, 30));
    }

    /** A posted amount that is required. */
    protected function amount(string $field = 'amount'): string
    {
        return $this->number($field) ?? throw new \DomainException('Enter an amount.');
    }

    protected function box(string $field): int
    {
        return $this->text($field) === '1' ? 1 : 0;
    }
}
