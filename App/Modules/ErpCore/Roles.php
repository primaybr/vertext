<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use Core\Database\Connection;

/** The ready-made roles of all ERP modules. They leave together with ERP Core. */
final class Roles extends \App\CMS\Roles
{
    public static function remove(Connection $db, string $modules = 'erp-'): void
    {
        parent::remove($db, $modules);
    }
}
