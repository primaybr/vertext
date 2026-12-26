<?php

declare(strict_types=1);

namespace App\Modules\Shop\Controllers\Admin;

use App\CMS\ModuleLoader;
use App\CMS\Publication;
use App\Modules\Shop\Settings;
use Core\Database\Connection;

class SettingsController extends ShopController
{
    public function index(): void
    {
        $this->requirePermission('shop.settings');
        $this->adminRender('modules/shop/admin/settings', ['settings' => Settings::all(), 'canAsk' => ModuleLoader::isEnabled('contact')], 'Shop Settings', 'shop.settings');
    }

    public function save(): void
    {
        $this->act('shop.settings', 'shop.settings.update', function (Connection $db): array {
            Settings::save($db, [
                'shop_title' => $this->text('shop_title', 100), 'shop_intro' => $this->text('shop_intro', 500), 'shop_per_page' => $this->text('shop_per_page'), 'shop_note' => $this->text('shop_note', 300),
                'shop_show_code' => $this->text('shop_show_code') === '1' ? '1' : '0',
            ] + (ModuleLoader::isEnabled('contact') ? ['shop_ask' => $this->text('shop_ask') === '1' ? '1' : '0'] : []));

            return ['message' => 'Settings saved.', 'after' => static fn() => Publication::changed('settings')];
        });
    }
}
