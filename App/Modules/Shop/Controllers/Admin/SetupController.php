<?php

declare(strict_types=1);

namespace App\Modules\Shop\Controllers\Admin;

use App\CMS\Auth;
use App\CMS\Currency;
use App\CMS\I18n;
use App\CMS\ModuleLoader;
use App\CMS\Publication;
use App\Modules\Shop\Channels;
use App\Modules\Shop\Listings;
use App\Modules\Shop\Samples;
use App\Modules\Shop\Settings;
use App\Modules\Shop\Setup;
use Core\Database\Connection;

/** The first setup of the shop. It offers only what the user may also change elsewhere. */
class SetupController extends ShopController
{
    public function form(): void
    {
        $this->requirePermission('shop.settings');
        $db     = $this->connection();
        $fields = ['shop_title' => ['label' => 'Name of the shop', 'value' => Settings::all()['shop_title'], 'attrs' => ['maxlength' => 100, 'required' => true]]];

        $current = Currency::current();
        if (self::maySetCurrency()) {
            $options = array_map(static fn(array $currency): string => $currency['label'], Currency::COMMON);
            $code    = $current['currency_code'] === 'USD' && I18n::getDefaultLocale() === 'id' ? 'IDR' : $current['currency_code'];
            $fields['currency'] = ['label' => 'Currency', 'type' => 'select', 'options' => $options + [$current['currency_code'] => $current['currency_code'] . ', as it is now'], 'value' => $code,
                'help' => 'For the whole site. Others, and how numbers are written, are under Settings.'];
        } else {
            $module = ModuleLoader::manifests()[Currency::module() ?? '']['name'] ?? null;
            $fields['h-currency'] = ['label' => "Currency: {$current['currency_code']}", 'type' => 'heading', 'help' => $module === null ? 'Somebody with access to Settings can change it.' : "{$module} decides about it, under Company."];
        }
        if (Auth::can('shop.channels')) {
            $channels = Channels::list($db);
            $fields['channels'] = ['label' => 'Where can customers buy?', 'type' => 'checks', 'options' => array_column($channels, 'name', 'id'),
                'value' => array_column(array_filter($channels, static fn(array $channel): bool => (bool) $channel['is_active']), 'id'), 'help' => 'You can add others under Shop > Marketplaces, and the link of each product later.'];
        }
        if (self::mayAddSamples() && Samples::fit($db)) {
            $fields['samples'] = ['label' => 'Add sample products', 'type' => 'check', 'help' => 'Six products with pictures, to see and design the shop with. Visitors see them too. One click removes them again.'];
        } elseif (Auth::can('shop.listings') && ($count = Listings::count($db, 'out')) > 0) {
            $fields['publish'] = ['label' => $count === 1 ? 'Show the product of the catalogue in the shop' : "Show all {$count} products of the catalogue in the shop", 'type' => 'check', 'help' => 'You can also choose them one by one later.'];
        }
        $this->ask('/admin/shop/setup', $fields, 'Set up', 'You can change all of this afterwards.');
    }

    public function run(): void
    {
        set_time_limit(300);
        $this->act('shop.settings', 'shop.setup', function (Connection $db): array {
            $products = match (true) {
                $this->text('samples') === '1' && self::mayAddSamples()       => 'samples',
                $this->text('publish') === '1' && Auth::can('shop.listings') => 'all',
                default                                                      => '',
            };
            $added = Setup::run($db, $this->text('shop_title', 100), $products,
                self::maySetCurrency() && $this->text('currency') !== '' ? $this->text('currency') : null,
                Auth::can('shop.channels') ? $this->list('channels') ?? [] : null);

            return ['message' => 'Your shop is set up.' . ($added === 0 ? '' : ($added === 1 ? ' It has 1 product.' : " It has {$added} products.")),
                'details' => ['products' => $products, 'added' => $added], 'redirect' => '/admin/shop', 'after' => static fn() => Publication::changed('settings')];
        });
    }

    public function removeSamples(): void
    {
        $this->act('catalog.manage', 'shop.samples.remove', static function (Connection $db): array {
            if (!self::mayAddSamples()) {
                throw new \DomainException('You do not have permission to change the shop.');
            }
            Samples::remove($db);

            return ['message' => 'Sample products removed.', 'redirect' => '/admin/shop', 'after' => static fn() => Publication::changed('settings')];
        });
    }

    private static function maySetCurrency(): bool
    {
        return Currency::module() === null && Auth::can('settings.manage');
    }

    public static function mayAddSamples(): bool
    {
        return Auth::can('catalog.manage') && Auth::can('shop.listings') && Auth::can('shop.prices');
    }
}
