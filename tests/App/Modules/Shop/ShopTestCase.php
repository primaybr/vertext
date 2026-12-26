<?php

declare(strict_types=1);

namespace Tests\App\Modules\Shop;

use App\CMS\Tx;
use App\Modules\Catalog\Groups;
use App\Modules\Shop\Listings;
use App\Modules\Shop\Module;
use App\Modules\Shop\Prices;
use App\Modules\Shop\Storefront;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Modules\Catalog\CatalogTestCase;
use Tests\App\Support\FixtureModule;

/** The shop next to the catalogue, without the ERP unless a test installs it. */
abstract class ShopTestCase extends CatalogTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->install(new Module());
        FixtureModule::load('Catalog', 'Shop');
    }

    protected function tearDown(): void
    {
        $this->uninstall(new Module()); // its tables refer to the catalogue
        (new Model('settings'))->clearAllCache();
        parent::tearDown();
    }

    /** @return string Id of the listing */
    protected function publish(string $itemId, array $data = []): string
    {
        return Tx::run(static fn(Connection $db): string => Listings::save($db, $itemId, $data + ['status' => 'published']));
    }

    protected function sell(string $name, string $price = '100', array $data = []): string
    {
        $this->publish($id = $this->product($name, $data + ['sales_price' => $price]));

        return $id;
    }

    /** A shirt in two sizes and three colours. @return array{0: string, 1: array<string, string>} Its id, and the ids of the variants by "M / Red" */
    protected function shirt(string $price = '100', array $data = []): array
    {
        $unit = $this->unit('PCS');
        $id   = Tx::run(static function (Connection $db) use ($price, $data, $unit): string {
            $id = Groups::save($db, null, $data + ['name' => 'Shirt', 'options' => [['name' => 'Size', 'values' => ['M', 'L']], ['name' => 'Colour', 'values' => ['Red', 'Blue', 'Green']]]]);
            Groups::generate($db, $id, Groups::missing($db, ['id' => $id] + Model::on($db, 'catalog_product_groups')->where('id', $id)->get(1)), ['unit_id' => $unit, 'sales_price' => $price], 'SHIRT');

            return $id;
        });
        $variants = [];
        foreach ($this->rows("SELECT id, name FROM erp_products WHERE group_id = '{$id}'") as $row) {
            $variants[substr($row['name'], strlen('Shirt - '))] = $row['id'];
        }

        return [$id, $variants];
    }

    /** @param array<string, array{0: ?string, 1?: ?string}> $prices Price and sale price by product id */
    protected function price(string $itemId, array $prices, ?string $from = null, ?string $until = null): void
    {
        $prices = array_map(static fn(array $pair): array => ['price' => $pair[0], 'sale_price' => $pair[1] ?? null], $prices);
        Tx::run(static fn(Connection $db) => Prices::save($db, $itemId, $prices, $from, $until));
    }

    /** @return list<string> Names in the order of the shop */
    protected function names(array $set = [], string $sort = 'name'): array
    {
        return array_column(Storefront::products($this->db(), [$set], $sort), 'name');
    }

    /** @return array<string, array> The offers of a published product by code */
    protected function offers(string $slug): array
    {
        return array_column(Storefront::find($this->db(), $slug)['offers'], null, 'code');
    }

    protected function in(int $minutes): string
    {
        return date('Y-m-d H:i:s', time() + $minutes * 60);
    }
}
