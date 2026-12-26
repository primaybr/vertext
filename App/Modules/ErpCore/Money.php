<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

/** Amounts in the currency of the company, whatever the site itself uses. */
final class Money extends \App\CMS\Money
{
    protected static function currency(): array
    {
        return Company::current();
    }
}
