<?php

declare(strict_types=1);

namespace App\Modules\Shop\Controllers\Admin;

use App\Modules\Catalog\Details;
use App\Modules\Shop\Channels;
use Core\Database\Connection;
use Core\Model;

/** Marketplaces. */
class ChannelsController extends ShopController
{
    public function index(): void
    {
        $this->requirePermission('shop.view');
        $this->adminRender('modules/shop/admin/channels', ['channels' => Channels::list($this->connection())], 'Marketplaces', 'shop.channels');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('shop.channels');
        $row = $id === '' ? [] : $this->find('shop_channels', $id);
        $this->ask('/admin/shop/channels/' . ($id === '' ? 'store' : "{$id}/update"), [
            'name'      => ['label' => 'Name', 'value' => $row['name'] ?? '', 'col' => 'col-md-8', 'help' => 'Shown on the button in the shop.', 'attrs' => ['maxlength' => 60, 'required' => true]],
            'position'  => ['label' => 'Order', 'type' => 'number', 'value' => (int) ($row['position'] ?? 0), 'col' => 'col-md-4', 'help' => 'Lower comes first.', 'attrs' => ['min' => 0, 'max' => 9999]],
            'hosts'     => ['label' => 'Websites', 'type' => 'textarea', 'rows' => 3, 'value' => implode("\n", Details::decode($row['hosts'] ?? '[]')), 'help' => 'One per line, such as shopee.co.id. Only links to these are accepted, including names in front of them.', 'attrs' => ['required' => true]],
            'is_active' => ['label' => 'Show its buttons in the shop', 'type' => 'check', 'value' => $row['is_active'] ?? true],
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('shop.channels', $id === '' ? 'shop.channel.create' : 'shop.channel.update', function (Connection $db) use ($id): array {
            $name  = $this->text('name', 60);
            $saved = Channels::save($db, $id === '' ? null : $id, [
                'name' => $name, 'position' => (int) $this->text('position'), 'is_active' => $this->text('is_active') === '1',
                'hosts' => array_values(array_filter(preg_split('/[\s,;]+/', $this->text('hosts', 2000)) ?: [])),
            ]);

            return ['message' => "\"{$name}\" saved.", 'id' => $saved, 'details' => ['name' => $name]];
        });
    }

    public function delete(string $id): void
    {
        $this->act('shop.channels', 'shop.channel.delete', static function (Connection $db) use ($id): array {
            $name = Model::on($db, 'shop_channels')->select('name')->where('id', $id)->get(1)['name'] ?? '';
            Channels::delete($db, $id);

            return ['message' => 'Marketplace deleted.', 'id' => $id, 'details' => ['name' => $name]];
        });
    }
}
