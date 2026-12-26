<?php

declare(strict_types=1);

namespace App\Modules\Shop\Controllers\Admin;

use App\CMS\Money;
use App\Modules\Catalog\Controllers\Admin\CatalogController;
use Core\Database\Connection;
use Core\Model;

/** What the admin screens of the shop share. */
abstract class ShopController extends CatalogController
{
    protected string $module = 'shop';

    private ?Model $orm = null;

    /** The connection for reading; kept with the model, which would return it to the pool. */
    protected function connection(): Connection
    {
        return ($this->orm ??= new Model('shop_listings'))->db;
    }

    /** An amount as typed, or null when the field is empty. @throws \DomainException The message is meant for the user */
    protected static function amount(string $input): ?string
    {
        return $input === '' ? null : Money::parse($input);
    }

    /** Fields for when a sale begins and ends. @return array<string, array> */
    protected static function periodFields(?string $from = null, ?string $until = null): array
    {
        $time = static fn(?string $value): string => $value === null ? '' : date('Y-m-d\TH:i', strtotime($value));

        return [
            'sale_from'  => ['label' => 'Begins', 'type' => 'datetime-local', 'value' => $time($from), 'col' => 'col-md-6', 'help' => 'At once when empty.'],
            'sale_until' => ['label' => 'Ends', 'type' => 'datetime-local', 'value' => $time($until), 'col' => 'col-md-6', 'help' => 'Goes on until you end it when empty.'],
        ];
    }
}
